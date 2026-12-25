<?php

namespace App\Http\Requests;

use App\Models\DocumentItem;
use App\Services\Documents\DocumentService;

class DocumentContentRequest extends Request
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('document')) ?? false;
    }

    public function rules(): array
    {
        return [
            'fields' => 'array',
            'fields.*' => 'nullable|string|max:1000',
            'person' => 'array:'.implode(',', array_keys(DocumentService::PERSON_FIELDS)),
            'person.*' => 'nullable|string|max:191',
            'person.name' => 'sometimes|required|string|max:191',
            'items' => 'array',
            'items.*' => 'array:'.implode(',', array_keys(DocumentItem::EDITABLE)),
            'items.*.*' => 'nullable|string|max:191',
            'swap' => 'array',
            'swap.*' => 'required|integer',
            'asset_ids' => 'required_with:pick_assets|array|min:1',
            'asset_ids.*' => 'integer',
        ];
    }
}
