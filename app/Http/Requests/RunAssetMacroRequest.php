<?php

namespace App\Http\Requests;

use App\Services\AssetMacros;
use Illuminate\Validation\Rule;

class RunAssetMacroRequest extends Request
{
    public array $assetMacro;

    public function authorize(): bool
    {
        $this->assetMacro = AssetMacros::findFor($this->input('macro'), $this->route('asset'), $this->user());

        return true;
    }

    /**
     * What the workshop label prints. Only a macro that opens a maintenance has a use for it.
     */
    public function rules(): array
    {
        if (! $this->assetMacro['maintenance_type_id']) {
            return [];
        }
        $asked = array_filter($this->assetMacro['ask'], fn (string $answer) => $answer !== 'hidden');
        $rules = [
            'notes' => ['string'],
            'supplier_id' => ['integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'sent_at' => ['date'],
            'sent_via' => ['string', 'max:100'],
        ];

        foreach ($rules as $key => $rule) {
            $rules[$key] = isset($asked[$key]) ? [$asked[$key] === 'required' ? 'required' : 'nullable', ...$rule] : ['exclude'];
        }

        return ['name' => ['required', 'string', 'max:100']] + $rules;
    }

    /**
     * What was filled in, and the default workshop of the macro when it was not asked.
     */
    public function details(): array
    {
        return $this->validated() + ['supplier_id' => $this->assetMacro['supplier_id']];
    }

    public function attributes(): array
    {
        return [
            'name' => trans('documents.workshop.fault'),
            'notes' => trans('macros.fault_notes'),
            'supplier_id' => trans('documents.workshop.sent_to'),
            'sent_at' => trans('documents.workshop.sent_at'),
            'sent_via' => trans('documents.workshop.sent_via'),
        ];
    }
}
