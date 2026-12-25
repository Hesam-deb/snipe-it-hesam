<?php

namespace App\Services\Documents;

use App\Events\Documents\DocumentCancelled;
use App\Events\Documents\DocumentGenerated;
use App\Events\Documents\DocumentSigned;
use App\Models\Asset;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\DocumentTemplateVersion;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Document lifecycle orchestrator (spec §8): draft/generate → pending →
 * partially signed → signed (+ cancelled). Signed or cancelled documents are
 * immutable — the stored PDF and its SHA-256 are the legal record.
 */
class DocumentService
{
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

            foreach ($assets as $asset) {
                $this->snapshotAsset($document, $asset, isset($checkout['new_asset_ids']) ? in_array($asset->id, $checkout['new_asset_ids']) : null);
            }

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
            $changed->setRelation('items', $changed->items()->orderBy('id')->get());
            $first = collect($changed->items->first()->snapshot)->except(['id', 'is_new'])->mapWithKeys(fn ($value, $field) => ['asset.'.$field => $value]);
            $changed->data = [...$changed->data, ...$first, 'document.number' => $changed->number];
            $this->renderAndStore($changed);
        }

        $this->audit->logGenerated($rest, $actor);
        DocumentGenerated::dispatch($rest, $actor);
    }

    /**
     * Fill in the empty form fields. Not after a signature: that person signed the text as it was.
     *
     * @param  array<string, ?string>  $values  by field key
     */
    public function fillFields(Document $document, array $values): void
    {
        DB::transaction(function () use ($document, $values) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->isImmutable() || $document->signatures()->exists()) {
                throw new RuntimeException(trans('documents.general.fields_locked'));
            }
            $allowed = app(DocumentLayout::class)->emptyFields($document);
            $document->data = [...$document->data, ...array_intersect_key(Arr::prependKeysWith($values, 'field.'), $allowed)];
            $this->renderAndStore($document);
        });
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
        DocumentItem::create([
            'document_id' => $document->id,
            'item_id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'model_name' => $asset->model?->name,
            'manufacturer_name' => $asset->model?->manufacturer?->name,
            'serial' => $asset->serial,
            'status_name' => $asset->assetstatus?->name,
            'snapshot' => [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
                'name' => $asset->name,
                'model' => $asset->model?->name,
                'manufacturer' => $asset->model?->manufacturer?->name,
                'serial' => $asset->serial,
                'location' => $asset->location?->name,
                'purchase_date' => (string) $asset->purchase_date,
                'warranty_expiration' => ($asset->warranty_months && $asset->purchase_date) ? (string) $asset->warranty_expires : '',
                'status' => $asset->assetstatus?->name,
                'is_new' => $isNew,
            ],
        ]);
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
                'purchase_date' => (string) $asset->purchase_date,
                'warranty_expiration' => ($asset->warranty_months && $asset->purchase_date) ? (string) $asset->warranty_expires : '',
                'status' => $asset->assetstatus?->name,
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
