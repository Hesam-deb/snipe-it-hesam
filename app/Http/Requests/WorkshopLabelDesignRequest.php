<?php

namespace App\Http\Requests;

use App\Models\DocumentTemplate;
use App\Services\Documents\WorkshopLabelDesign;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WorkshopLabelDesignRequest extends Request
{
    public function authorize(): bool
    {
        return $this->user()->can('update', DocumentTemplate::class);
    }

    public function rules(): array
    {
        return [
            'language' => ['required', Rule::in(WorkshopLabelDesign::LANGUAGES)],
            'date_type' => ['required', Rule::in(WorkshopLabelDesign::DATE_TYPES)],
            'font_family' => ['required', Rule::in(array_keys(WorkshopLabelDesign::FONTS))],
            'custom_font' => ['nullable', 'file', 'max:4096', 'extensions:ttf'],
            'title' => ['nullable', 'string', 'max:60'],
            'show_logo' => ['required', 'boolean'],
            'default_size' => ['required', Rule::in(array_keys(WorkshopLabelDesign::SIZES))],
            'text_scale' => ['required', 'integer', 'between:80,130'],
            'color' => ['required', 'regex:/\A#[0-9a-f]{6}\z/i'],
            'layout' => ['sometimes', Rule::in(WorkshopLabelDesign::LAYOUTS)],
            'fields' => ['required', 'array', 'max:'.WorkshopLabelDesign::MAX_FIELDS],
            'fields.*.key' => ['required', 'string', 'distinct', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! WorkshopLabelDesign::isKey($value)) {
                    $fail(trans('validation.in', ['attribute' => trans('documents.workshop.design.field')]));
                }
            }],
            'fields.*.label' => ['nullable', 'string', 'max:60'],
            'fields.*.width' => ['required', Rule::in(array_keys(WorkshopLabelDesign::WIDTHS))],
            'fields.*.visible' => ['required', 'boolean'],
            'fields.*.large' => ['required', 'boolean'],
            'fields.*.tall' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('font_family') === 'custom' && ! $this->hasFile('custom_font') && ! WorkshopLabelDesign::current()['custom_font']) {
                $validator->errors()->add('custom_font', trans('documents.custom.font_required'));
            }
            $visible = array_filter($this->input('fields'), fn (array $field) => filter_var($field['visible'], FILTER_VALIDATE_BOOLEAN));
            if ($visible === []) {
                $validator->errors()->add('fields', trans('documents.workshop.design.needs_field'));
            }
            foreach ($visible as $field) {
                if (! isset(WorkshopLabelDesign::FIELDS[$field['key']]) && blank($field['label'] ?? null)) {
                    $validator->errors()->add('fields', trans('documents.workshop.design.needs_name'));
                }
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'custom_font' => trans('documents.workshop.design.font_file'),
            'title' => trans('documents.workshop.design.title'),
            'text_scale' => trans('documents.workshop.design.text_scale'),
            'color' => trans('documents.workshop.design.color'),
            'fields' => trans('documents.workshop.design.fields'),
            'fields.*.label' => trans('documents.workshop.design.label'),
        ];
    }
}
