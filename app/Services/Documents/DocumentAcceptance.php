<?php

namespace App\Services\Documents;

use App\Enums\FileStorage;
use App\Events\CheckoutAccepted;
use App\Helpers\Helper;
use App\Mail\CheckoutAcceptanceResponseMail;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AcceptanceItemAcceptedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * One signature instead of two: a signed handover document also settles
 * Snipe-IT's own acceptance requests for the items on it.
 */
class DocumentAcceptance
{
    /** The newest open document whose signature will settle this request. */
    public function openDocumentFor(CheckoutAcceptance $acceptance): ?Document
    {
        if ($acceptance->checkoutable_type !== Asset::class || ! $acceptance->checkoutable) {
            return null;
        }

        return Document::forAsset($acceptance->checkoutable_id)
            ->forUser($acceptance->assigned_to_id)
            ->whereIn('status', Document::OPEN_STATUSES)
            ->where('created_at', '>=', $acceptance->created_at)
            ->latest('id')
            ->get()
            ->first(fn (Document $document) => $this->covers($document, $acceptance->checkoutable));
    }

    public function settle(Document $document): void
    {
        CheckoutAcceptance::pending()
            ->where('checkoutable_type', Asset::class)
            ->whereIn('checkoutable_id', $document->items()->pluck('item_id'))
            ->where('assigned_to_id', $document->assigned_to_id)
            // A later checkout of the same item needs its own signature.
            ->where('created_at', '<=', $document->created_at)
            ->with(['checkoutable', 'assignedTo'])
            ->get()
            ->filter(fn (CheckoutAcceptance $acceptance) => $acceptance->checkoutable && $this->covers($document, $acceptance->checkoutable))
            ->each(fn (CheckoutAcceptance $acceptance) => $this->accept($acceptance, $document));
    }

    /** Only a handover signed by the employee counts, and an item with a EULA needs a document with terms. */
    private function covers(Document $document, Asset $asset): bool
    {
        return in_array($document->type, ['checkout', 'handover'], true)
            && in_array('employee', $document->signatureProgress()['required'], true)
            && ($document->templateVersion?->eula_enabled || ! $asset->getEula());
    }

    private function accept(CheckoutAcceptance $acceptance, Document $document): void
    {
        // A copy, because Snipe-IT can purge acceptance files; the document's own PDF must stay.
        $file = $document->number.'-'.$acceptance->id.'.pdf';
        if (! Storage::copy($document->pdf_path, FileStorage::EulaPdfs->privateStorageKey().$file)) {
            throw new RuntimeException(trans('admin/users/message.accept_pdf_write_failed'));
        }

        $terms = $document->templateVersion->eula_enabled ? app(DocumentLayout::class)->terms($document) : null;
        if (! $acceptance->accept(null, $terms, $file, trans('documents.general.document').' '.$document->number)) {
            return; // answered elsewhere in the meantime
        }

        event(new CheckoutAccepted($acceptance));
        DB::afterCommit(fn () => $this->notify($acceptance));
    }

    /** The same messages as an answer on the acceptance page. A mail problem never undoes a signature. */
    private function notify(CheckoutAcceptance $acceptance): void
    {
        $asset = $acceptance->checkoutable;

        try {
            $acceptance->notify((new AcceptanceItemAcceptedNotification([
                'item_tag' => $asset->asset_tag,
                'item_name' => $asset->display_name,
                'item_model' => $asset->model?->name,
                'item_serial' => $asset->serial,
                'item_status' => $asset->status?->name,
                'accepted_date' => Helper::getFormattedDateObject($acceptance->accepted_at, 'datetime', false),
                'assigned_to' => $acceptance->assignedTo?->display_name,
                'company_name' => $asset->company?->name ?? Setting::getSettings()->site_name,
                'qty' => $acceptance->qty ?? 1,
                'note' => $acceptance->note,
            ]))->locale(Setting::getSettings()->locale));

            $recipient = $acceptance->alert_on_response_id ? User::find($acceptance->alert_on_response_id) : null;
            if ($recipient?->email) {
                Mail::to($recipient)->send(new CheckoutAcceptanceResponseMail($acceptance, $recipient, true));
            }
        } catch (\Throwable $e) {
            Log::warning($e);
        }
    }
}
