<?php

namespace App\Services\Documents;

use App\Events\Documents\DocumentCancelled;
use App\Events\Documents\DocumentGenerated;
use App\Events\Documents\DocumentSigned;
use App\Models\Asset;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\DocumentTemplateVersion;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Document lifecycle orchestrator (spec §8): draft/generate → pending →
 * partially signed → signed (+ cancelled). Signed or cancelled documents are
 * immutable — the stored PDF and its SHA-256 are the legal record.
 */
class DocumentService
{
    /** Person details that can be corrected on an unsigned document, with their label. */
    public const PERSON_FIELDS = [
        'name' => 'general.name',
        'employee_id' => 'general.employee_number',
        'job_title' => 'admin/users/table.title',
        'department' => 'general.department',
        'email' => 'general.email',
    ];

    public function __construct(
        private DocumentNumberService $numbers = new DocumentNumberService,
        private PdfService $pdfs = new PdfService,
        private DocumentAuditService $audit = new DocumentAuditService,
    ) {}

    /**
     * Generate a document from a published template version.
     *
     * @param  Collection<int,Asset>  $assets
     */
    public function generate(
        DocumentTemplateVersion $version,
        User $assignee,
        Collection $assets,
        array $checkout = [],
        ?User $actor = null,
        ?int $checkoutLogId = null,
    ): Document {
        if ($assets->isEmpty()) {
            throw new RuntimeException('A document needs at least one asset.');
        }

        $template = $version->template;
        $type = $version->snapshotField('type', $template->type);

        return DB::transaction(function () use ($version, $type, $assignee, $assets, $checkout, $actor, $checkoutLogId) {
            $number = $this->numbers->next($type);

            $document = Document::create([
                'number' => $number,
                'type' => $type,
                'status' => Document::STATUS_GENERATED,
                'document_template_version_id' => $version->id,
                'assigned_to_id' => $assignee->id,
                'company_id' => $assignee->legacy_company_id,
                'checkout_log_id' => $checkoutLogId,
                'notes' => $checkout['notes'] ?? null,
                'data' => PlaceholderRenderer::buildContext($this->payload($type, $number, $assignee, $assets, $checkout, $actor)),
                'created_by' => $actor?->id,
            ]);

            if (! array_key_exists('new_asset_ids', $checkout) && in_array($type, ['checkout', 'handover'], true) && Setting::getSettings()->checkout_document_assets === 'separate') {
                $checkout['new_asset_ids'] = $assets->reject(fn (Asset $asset) => $this->signedFor($assignee, $asset))->modelKeys();
            }
            foreach ($assets as $asset) {
                $this->snapshotAsset($document, $asset, isset($checkout['new_asset_ids']) ? in_array($asset->id, $checkout['new_asset_ids']) : null);
            }

            $document->data = [...$document->data, 'document.time' => $this->printTime($document)];
            $document->setRelation('items', $document->items()->get());
            $this->renderAndStore($document);

            $this->audit->logGenerated($document, $actor);
            DocumentGenerated::dispatch($document, $actor);

            return $document;
        });
    }

    /**
     * Convenience for the checkout hook: latest published version of the
     * active template for the type, or null when none exists.
     */
    public function latestVersionForType(string $type): ?DocumentTemplateVersion
    {
        $template = \App\Models\DocumentTemplate::active()->ofType($type)
            ->with('currentVersion')
            ->first();

        return $template?->currentVersion;
    }

    /**
     * Called by SignatureService after each signature row is written.
     * Moves the document to partially_signed / signed and finalizes the PDF.
     */
    public function onSignatureRecorded(Document $document, ?User $actor = null): Document
    {
        $document->refresh();
        $progress = $document->signatureProgress();
        $complete = empty(array_diff($progress['required'], $progress['obtained']));

        if ($complete) {
            $this->transition($document, Document::STATUS_SIGNED);
            $document->signed_at = now();

            // Final render embeds the captured signature images
            $document->setRelation('items', $document->items()->get());
            $this->renderAndStore($document);

            $latest = $document->signatures()->latest('signed_at')->first();
            $this->audit->logSignature($document, $latest, $actor);
            app(DocumentAcceptance::class)->settle($document);
            $this->expireCoveredDocuments($document);
            DocumentSigned::dispatch($document->refresh(), $latest);
        } else {
            $this->transition($document, Document::STATUS_PARTIALLY_SIGNED);
            $document->save();

            $latest = $document->signatures()->latest('signed_at')->first();
            $this->audit->logSignature($document, $latest, $actor);
        }

        return $document->refresh();
    }

    /**
     * Present the document for signatures (generated → pending_signature).
     */
    public function markPendingSignature(Document $document, ?User $actor = null): Document
    {
        $this->transition($document, Document::STATUS_PENDING_SIGNATURE);
        $document->save();

        return $document;
    }

    public function cancel(Document $document, User $actor, string $reason): Document
    {
        $this->transition($document, Document::STATUS_CANCELLED);
        $document->cancelled_at = now();
        $document->cancel_reason = $reason;
        $document->save();

        $this->audit->logCancelled($document, $actor, $reason);
        DocumentCancelled::dispatch($document, $actor);

        return $document;
    }

    /**
     * Sign for some of the assets: the others move to their own document, which stays unsigned.
     *
     * @param  int[]  $assetIds
     */
    public function keepOnly(Document $document, array $assetIds, User $actor): void
    {
        $others = $document->items()->whereNotIn('item_id', $assetIds)->get();
        if ($others->isEmpty()) {
            return;
        }
        // Somebody already signed for the full list.
        if ($others->count() === $document->items()->count() || $document->signatures()->exists()) {
            throw new RuntimeException(trans('documents.general.pick_assets_invalid'));
        }

        $rest = $document->replicate(['pdf_path', 'pdf_sha256']);
        $rest->number = $this->numbers->next($document->type);
        $rest->status = Document::STATUS_PENDING_SIGNATURE;
        $rest->save();
        $others->each(fn (DocumentItem $item) => $item->update(['document_id' => $rest->id]));

        foreach ([$document, $rest] as $changed) {
            $this->refreshItems($changed);
        }

        $this->audit->logGenerated($rest, $actor);
        DocumentGenerated::dispatch($rest, $actor);
    }

    /**
     * The document this person signed for the asset since they last received it. Without one the asset counts as new.
     */
    public function signedFor(User $user, Asset $asset): ?Document
    {
        return Document::forUser($user->id)->forAsset($asset->id)
            ->whereIn('type', ['checkout', 'handover'])
            ->where('status', Document::STATUS_SIGNED)
            ->when($asset->last_checkout, fn ($query, $received) => $query->where('signed_at', '>=', $received))
            ->with('templateVersion')->orderByDesc('id')->get()
            ->first(fn (Document $document) => in_array('employee', $document->signatureProgress()['required'], true));
    }

    /**
     * The newest form this person has for the asset since they last received it, signed or not.
     */
    public function currentHandover(User $user, Asset $asset): ?Document
    {
        return Document::forUser($user->id)->forAsset($asset->id)
            ->whereIn('type', ['checkout', 'handover'])
            ->where('status', '!=', Document::STATUS_CANCELLED)
            ->whereNull('replaced_by_id')
            ->when($asset->last_checkout, fn ($query, $received) => $query->where('created_at', '>=', $received))
            ->latest('id')->first();
    }

    public function isEditable(Document $document): bool
    {
        return ! $document->isImmutable() && ! $document->signatures()->exists();
    }

    /**
     * Correct what is written on the document. Not after a signature: that person signed the text as it was.
     * The inventory and the agreement itself never change here.
     *
     * @param  array{fields?: array<string, ?string>, person?: array<string, ?string>, items?: array<int, array<string, ?string>>, swap?: array<int, int>, asset_ids?: int[]}  $input
     */
    public function updateContent(Document $document, array $input, User $actor): void
    {
        DB::transaction(function () use ($document, $input, $actor) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if (! $this->isEditable($document)) {
                throw new RuntimeException(trans('documents.general.fields_locked'));
            }

            $labels = app(DocumentLayout::class)->emptyFields($document);
            $values = array_intersect_key(Arr::prependKeysWith($input['fields'] ?? [], 'field.'), $labels);
            foreach (array_intersect_key($input['person'] ?? [], self::PERSON_FIELDS) as $field => $value) {
                $values['user.'.$field] = Str::squish((string) $value);
            }
            $changes = [];
            foreach ($values as $key => $value) {
                $this->noteChange($changes, $labels[$key] ?? $key, $document->data[$key] ?? '', $value);
            }
            $document->data = [...$document->data, ...$values];

            $swapped = [];
            foreach ($document->items()->whereIn('id', array_keys($input['swap'] ?? []))->get() as $item) {
                $asset = Asset::with(['model.manufacturer', 'status', 'location', 'defaultLoc'])->findOrFail($input['swap'][$item->id]);
                Gate::forUser($actor)->authorize('view', $asset);
                $this->noteChange($changes, trans('general.asset'), $item->asset_tag, $asset->asset_tag);
                $swapped[$item->item_id] = $asset->id;
                $isNew = isset($item->snapshot['is_new']) ? ! $this->signedFor($document->assignedTo, $asset) : null;
                $item->update($this->itemAttributes($asset, $isNew) + ['condition' => null]);
            }
            if ($document->items()->pluck('item_id')->duplicates()->isNotEmpty()) {
                throw new RuntimeException(trans('documents.general.asset_twice'));
            }

            foreach ($document->items()->whereIn('id', array_keys($input['items'] ?? []))->get() as $item) {
                $snapshot = $item->snapshot;
                $tag = $item->asset_tag;
                foreach (array_intersect_key($input['items'][$item->id], DocumentItem::EDITABLE) as $field => $value) {
                    $value = Str::squish((string) $value);
                    $this->noteChange($changes, $tag.' '.$field, $item->{DocumentItem::EDITABLE[$field]}, $value);
                    $item->{DocumentItem::EDITABLE[$field]} = $snapshot[$field] = $value;
                }
                $item->snapshot = $snapshot;
                $item->save();
            }

            if (isset($input['asset_ids'])) {
                $this->keepOnly($document, array_map(fn ($id) => $swapped[(int) $id] ?? (int) $id, $input['asset_ids']), $actor);
            }
            $this->refreshItems($document);
            if ($changes) {
                $this->audit->logEdited($document, $actor, $changes);
            }
        });
    }

    public function printTime(Document $document): string
    {
        return app(DocumentLayout::class)->localizeNumbers(now()->format('H:i'), $document);
    }

    /**
     * Put the time of this printing on the document, so the stored PDF matches the paper.
     * shortcut: every new time leaves the previous PDF file behind, clean them up when storage matters.
     */
    public function stampPrintTime(Document $document, ?string $deliveredBy = null): Document
    {
        return DB::transaction(function () use ($document, $deliveredBy) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $version = $document->templateVersion;
            $changes = ['document.time' => $this->printTime($document)];
            // Another system hands over through one shared account: name the real person, once.
            $account = auth()->user();
            if ($deliveredBy && $document->created_by === $account?->id
                && ($document->data['current_user.name'] ?? '') === trim($account->first_name.' '.$account->last_name)) {
                $changes['current_user.name'] = $deliveredBy;
            }
            $template = json_encode($version->snapshot).$version->eula_body;
            $changes = array_filter($changes, fn ($value, $field) => ($document->data[$field] ?? '') !== $value && str_contains($template, $field), ARRAY_FILTER_USE_BOTH);
            if ($changes && $this->isEditable($document)) {
                $document->data = [...$document->data, ...$changes];
                $this->renderAndStore($document);
            }

            return $document;
        });
    }

    private function noteChange(array &$changes, string $label, ?string $old, ?string $new): void
    {
        if ((string) $old !== (string) $new) {
            $changes[] = $label.': "'.$old.'" → "'.$new.'"';
        }
    }

    private function refreshItems(Document $document): void
    {
        $document->setRelation('items', $document->items()->orderBy('id')->get());
        $first = collect($document->items->first()?->snapshot)->except(['id', 'is_new', 'condition'])->mapWithKeys(fn ($value, $field) => ['asset.'.$field => $value]);
        $document->data = [...$document->data, ...$first, 'document.number' => $document->number];
        $this->renderAndStore($document);
    }

    /** Unsigned checkout documents whose assets are all on this newer one would ask for the same signature twice. */
    public function cancelCoveredDrafts(Document $document, User $actor): void
    {
        $assetIds = $document->items()->pluck('item_id');

        Document::forUser($document->assigned_to_id)
            ->where('type', $document->type)
            ->where('id', '<', $document->id)
            ->whereNotNull('checkout_log_id')
            ->whereIn('status', Document::OPEN_STATUSES)
            ->whereDoesntHave('signatures')
            ->whereDoesntHave('items', fn ($items) => $items->whereNotIn('item_id', $assetIds))
            ->with('templateVersion')->get()
            ->filter(fn (Document $old) => $document->templateVersion->eula_enabled || ! $old->templateVersion->eula_enabled)
            ->each(fn (Document $old) => $this->cancel($old, $actor, trans('documents.general.replaced_by', ['number' => $document->number])));
    }

    /**
     * A signed handover expires once every asset the person still holds from it
     * is on a newer signed one. The status and PDF stay: they are the legal record.
     */
    private function expireCoveredDocuments(Document $signed): void
    {
        $documents = Document::forUser($signed->assigned_to_id)
            ->whereIn('type', ['checkout', 'handover'])
            ->where('status', Document::STATUS_SIGNED)
            ->whereNull('replaced_by_id')
            ->with(['items', 'templateVersion'])->orderByDesc('id')->get()
            ->filter(fn (Document $document) => in_array('employee', $document->signatureProgress()['required'], true));
        // Without scopes: an asset hidden from the signer is still held.
        $held = Asset::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('assigned_type', User::class)->where('assigned_to', $signed->assigned_to_id)
            ->whereIn('id', $documents->flatMap->items->pluck('item_id'))->pluck('id');

        $newest = $documents->first();
        $covered = [];
        $coveredWithTerms = [];
        foreach ($documents as $document) {
            $assetIds = $document->items->pluck('item_id')->intersect($held)->all();
            $hasTerms = (bool) $document->templateVersion->eula_enabled;
            if ($document->isNot($newest) && ! array_diff($assetIds, $hasTerms ? $coveredWithTerms : $covered)) {
                // Query builder, because signed documents refuse model updates.
                Document::whereKey($document->id)->update(['replaced_by_id' => $newest->id]);

                continue;
            }
            $covered = [...$covered, ...$assetIds];
            $coveredWithTerms = $hasTerms ? [...$coveredWithTerms, ...$assetIds] : $coveredWithTerms;
        }
    }

    public function logDownloaded(Document $document, ?User $actor): void
    {
        $this->audit->logDownloaded($document, $actor);
    }

    /**
     * Enforce the legal state machine (spec §8).
     */
    public function transition(Document $document, string $to): void
    {
        $allowed = Document::TRANSITIONS[$document->status] ?? [];

        if (! in_array($to, $allowed)) {
            throw new RuntimeException("Illegal transition {$document->status} → {$to} on {$document->number}.");
        }

        $document->status = $to;
    }

    /**
     * Render + persist the PDF with its SHA-256 (spec §10 immutability).
     */
    private function renderAndStore(Document $document): void
    {
        $bytes = $this->pdfs->generate($document);
        if (! preg_match('/\A[A-Za-z0-9_-]+\z/', $document->number)) {
            throw new RuntimeException('Document numbers may contain only letters, numbers, hyphens and underscores.');
        }
        $path = 'private_uploads/documents/'.$document->number.'-'.hash('sha256', $bytes).'.pdf';

        if (Storage::put($path, $bytes) === false) {
            throw new RuntimeException("Could not store PDF for {$document->number}.");
        }

        $document->pdf_path = $path;
        $document->pdf_sha256 = hash('sha256', $bytes);
        $document->save();
    }

    /**
     * Freeze the asset into document_items — the document never changes when
     * the live asset record later changes (spec §11 snapshots).
     */
    private function snapshotAsset(Document $document, Asset $asset, ?bool $isNew = null): void
    {
        DocumentItem::create(['document_id' => $document->id] + $this->itemAttributes($asset, $isNew));
    }

    private function itemAttributes(Asset $asset, ?bool $isNew): array
    {
        return [
            'item_id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'model_name' => $asset->model?->name,
            'manufacturer_name' => $asset->model?->manufacturer?->name,
            'serial' => $asset->serial,
            'status_name' => $asset->status?->name,
            'snapshot' => [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
                'name' => $asset->name,
                'model' => $asset->model?->name,
                'manufacturer' => $asset->model?->manufacturer?->name,
                'serial' => $asset->serial,
                'location' => $asset->location?->name,
                'default_location' => $asset->defaultLoc?->name,
                'purchase_date' => (string) $asset->purchase_date,
                'warranty_expiration' => ($asset->warranty_months && $asset->purchase_date) ? (string) $asset->warranty_expires : '',
                'status' => $asset->status?->name,
                'is_new' => $isNew,
            ],
        ];
    }

    /**
     * Build the placeholder payload for the renderer.
     *
     * @param  Collection<int,Asset>  $assets
     */
    private function payload(string $type, string $number, User $assignee, Collection $assets, array $checkout, ?User $actor): array
    {
        return [
            'company' => $assignee->company ?? null,
            'user' => $assignee,
            'checkout' => $checkout,
            'assets' => $assets->map(fn ($asset) => [
                'asset_tag' => $asset->asset_tag,
                'name' => $asset->name,
                'model' => $asset->model?->name,
                'manufacturer' => $asset->model?->manufacturer?->name,
                'serial' => $asset->serial,
                'location' => $asset->location?->name,
                'default_location' => $asset->defaultLoc?->name,
                'purchase_date' => (string) $asset->purchase_date,
                'warranty_expiration' => ($asset->warranty_months && $asset->purchase_date) ? (string) $asset->warranty_expires : '',
                'status' => $asset->status?->name,
            ])->all(),
            'current_user' => $actor,
            'document' => [
                'number' => $number,
                'type' => $type,
                'date' => now()->format('Y-m-d'),
            ],
        ];
    }
}
