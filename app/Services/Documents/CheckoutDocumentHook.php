<?php

namespace App\Services\Documents;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Checkout integration (spec §4): after a successful asset checkout to a
 * user, generate the matching document from the active template.
 *
 * Failure policy: a document problem never blocks or rolls back the
 * checkout itself. When require_checkout_document is on, the failure is
 * surfaced to the admin flash; when off, it is logged only.
 */
class CheckoutDocumentHook
{
    /** What a checkout document lists: the new assets, everything the person holds, or both in separate groups. */
    public const ASSET_MODES = ['new', 'all', 'separate'];

    public function __construct(
        private DocumentService $documents = new DocumentService,
    ) {}

    /**
     * @param  Collection<int,Asset>  $assets  assets that were just checked out
     * @return Document|null the generated document, or null when nothing
     *                       was generated (no active template configured, or
     *                       no asset in a category that needs a document)
     */
    public function afterCheckout(Collection $assets, User $target, ?User $admin): ?Document
    {
        // Read again, because a bulk checkout can skip some of the assets.
        $held = $target->assets()->withoutTrashed()->whereRelation('model.category', 'require_document', 1)->get();
        $new = $held->only($assets->modelKeys());
        if ($new->isEmpty()) {
            return null;
        }

        $settings = Setting::getSettings();
        $version = $this->documents->latestVersionForType('checkout');

        if (! $version) {
            if ($settings->require_checkout_document) {
                throw new \RuntimeException('require_checkout_document is enabled but no active checkout template with a published version exists.');
            }

            return null;
        }

        $mode = $settings->checkout_document_assets;
        $checkoutLogId = Actionlog::where('item_type', Asset::class)->whereIn('item_id', $new->modelKeys())
            ->where('target_id', $target->id)->where('action_type', 'checkout')->max('id');

        $document = $this->documents->generate($version, $target, $mode === 'new' ? $new : $new->concat($held->except($new->modelKeys())), [
            'date' => now()->format('Y-m-d'),
            'expected_return' => (string) $new->first()->expected_checkin,
            'new_asset_ids' => $mode === 'separate' ? $new->modelKeys() : null,
        ], $admin, $checkoutLogId);

        // Straight to awaiting signatures — the checkout already happened.
        $this->documents->markPendingSignature($document, $admin);
        if ($admin) {
            $this->documents->cancelCoveredDrafts($document, $admin);
        }

        return $document;
    }

    /**
     * Safe wrapper for controllers: never throws, never blocks.
     */
    public function afterCheckoutSafe(Collection $assets, User $target, ?User $admin): ?Document
    {
        try {
            return $this->afterCheckout($assets, $target, $admin);
        } catch (\Throwable $e) {
            Log::error('Checkout document generation failed: '.$e->getMessage(), [
                'asset_ids' => $assets->modelKeys(),
                'target_id' => $target->id,
            ]);

            return null;
        }
    }
}
