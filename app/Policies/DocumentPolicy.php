<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy extends SnipePermissionsPolicy
{
    protected function columnName()
    {
        return 'documents';
    }

    /**
     * Viewers plus the assignee themselves (spec §22 matrix).
     */
    public function view(User $user, $item = null)
    {
        if ($item instanceof Document && (int) $item->assigned_to_id === (int) $user->id) {
            return true;
        }

        return $user->hasAccess('documents.view') || $this->isSignInPlace($item);
    }

    /**
     * Signers: the assignee for their document, or holders of documents.sign.
     */
    public function sign(User $user, $item = null)
    {
        if ($item instanceof Document && (int) $item->assigned_to_id === (int) $user->id) {
            return true;
        }

        return $user->hasAccess('documents.sign') || $this->isSignInPlace($item);
    }

    public function signRole(User $user, Document $document, string $role, string $method = 'digital'): bool
    {
        if ($role === 'employee') {
            return (int) $document->assigned_to_id === (int) $user->id
                || ($method === 'printed' && $user->hasAccess('documents.sign'))
                || ($method === 'digital' && $this->isSignInPlace($document));
        }

        return $user->hasAccess('documents.sign');
    }

    /** The asset checkout sets this when the person signs on the screen of whoever hands over the asset. */
    private function isSignInPlace($item): bool
    {
        return $item instanceof Document && (int) session('sign_in_place_document_id') === (int) $item->id;
    }

    public function cancel(User $user, $item = null)
    {
        return $user->hasAccess('documents.cancel');
    }

    public function download(User $user, $item = null)
    {
        if ($item instanceof Document && (int) $item->assigned_to_id === (int) $user->id) {
            return true;
        }

        return $user->hasAccess('documents.download');
    }
}
