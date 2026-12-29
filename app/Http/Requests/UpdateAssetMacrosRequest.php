<?php

namespace App\Http\Requests;

use App\Services\AssetMacros;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAssetMacrosRequest extends Request
{
    public function authorize(): bool
    {
        return $this->user()->can('superuser');
    }

    /**
     * Cards are numbered as they were added, but are saved in the order they are on the page.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['macros' => array_values((array) $this->input('macros'))]);
    }

    public function rules(): array
    {
        return [
            'macros' => ['array', 'max:'.AssetMacros::MAX],
            'macros.*' => ['array'],
            'macros.*.name' => ['required', 'string', 'max:60', 'distinct'],
            'macros.*.color' => ['required', Rule::in(AssetMacros::COLORS)],
            'macros.*.category_ids' => ['array'],
            'macros.*.category_ids.*' => ['integer', 'exists:categories,id'],
            'macros.*.checkin' => ['required', 'boolean'],
            'macros.*.status_id' => ['nullable', 'integer', 'exists:status_labels,id'],
            'macros.*.location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'macros.*.maintenance' => ['required', 'in:none,open,complete'],
            'macros.*.maintenance_type_id' => ['nullable', 'required_if:macros.*.maintenance,open', 'integer', 'exists:maintenance_types,id'],
            'macros.*.supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'macros.*.ask' => ['array:'.implode(',', AssetMacros::QUESTIONS)],
            'macros.*.ask.*' => [Rule::in(AssetMacros::ANSWERS)],
            'macros.*.after' => ['required', Rule::in(AssetMacros::AFTER)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->input('macros') as $i => $macro) {
                if (! $this->boolean("macros.$i.checkin") && blank($macro['status_id'] ?? null) && blank($macro['location_id'] ?? null) && $macro['maintenance'] === 'none') {
                    $validator->errors()->add("macros.$i.checkin", trans('macros.needs_step'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['macros.*.name.distinct' => trans('macros.same_name'), 'macros.*.maintenance_type_id.required_if' => trans('macros.needs_type')];
    }

    public function attributes(): array
    {
        return ['macros.*.name' => trans('macros.name')];
    }

    /**
     * The macros as they are stored. What belongs to opening a maintenance is dropped from the others.
     */
    public function macros(): array
    {
        $id = fn (array $macro, string $key) => filled($macro[$key] ?? null) ? (int) $macro[$key] : null;

        return array_map(function (array $macro) use ($id) {
            $opens = $macro['maintenance'] === 'open';

            return [
                'name' => $macro['name'],
                'color' => $macro['color'],
                'category_ids' => array_map(intval(...), $macro['category_ids'] ?? []),
                'checkin' => (bool) $macro['checkin'],
                'status_id' => $id($macro, 'status_id'),
                'location_id' => $id($macro, 'location_id'),
                'complete' => $macro['maintenance'] === 'complete',
                'maintenance_type_id' => $opens ? $id($macro, 'maintenance_type_id') : null,
                'supplier_id' => $opens ? $id($macro, 'supplier_id') : null,
                'ask' => ($opens ? $macro['ask'] ?? [] : []) + AssetMacros::BLANK['ask'],
                'after' => $macro['after'],
            ];
        }, $this->validated('macros') ?? []);
    }
}
