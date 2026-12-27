<?php

namespace App\Services\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Logo and stamp images of a document template. A stored file is never replaced or deleted,
 * because published template versions keep pointing at it.
 */
class DocumentImages
{
    public const RULES = ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=3000,max_height=3000'];

    public function store(UploadedFile $file): array
    {
        $path = 'private_uploads/document-images/'.Str::uuid().($file->getMimeType() === 'image/png' ? '.png' : '.jpg');
        Storage::disk('local')->put($path, $file->getContent());

        return ['path' => $path, 'name' => $file->getClientOriginalName()];
    }

    public function bytes(?array $image): ?string
    {
        if (isset($image['inline'])) {
            return base64_decode($image['inline']); // unsaved upload, preview only
        }
        $path = (string) ($image['path'] ?? '');
        if (! preg_match('~\Aprivate_uploads/document-images/[a-f0-9-]{36}\.(png|jpg)\z~', $path)) {
            return null;
        }

        return Storage::disk('local')->exists($path) ? Storage::disk('local')->get($path) : null;
    }
}
