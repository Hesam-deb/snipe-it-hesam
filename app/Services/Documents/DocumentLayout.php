<?php

namespace App\Services\Documents;

use App\Helpers\Helper;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\Setting;
use App\Support\Jalali\Jalali;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DocumentLayout
{
    public const HEADER_DEFAULTS = [
        'show_header' => true, 'show_logo' => true, 'show_company' => true,
        'show_number' => true, 'show_date' => true, 'show_rule' => true,
        'show_title' => true, 'show_assignee' => true, 'show_assets' => true,
        'show_notes' => true, 'show_provenance' => true, 'show_revision' => true,
        'left_text' => '', 'right_text' => '', 'title' => '',
        'date_calendar' => 'both', 'date_format' => 'Y-m-d',
        'font_family' => 'dejavusans', 'font_size' => 9, 'header_size' => 9, 'logo_height' => 56,
        'heading_size' => 14, 'line_height' => 1.25,
        'margin_top' => 34, 'margin_bottom' => 20, 'margin_left' => 15, 'margin_right' => 15,
        'terms_position' => 'after_assets', 'alignment' => 'start',
        'color' => '#000000', 'fields' => [], 'fields_position' => 'top', 'asset_alignment' => 'start',
    ];

    /** Values with a default that someone can type over, by the key of what was typed. */
    private const DEFAULTED = ['blank_time' => 'document.time', 'blank_location' => 'asset.default_location'];

    /** A dotted line to write on, such as "Place: ..........", or one of the values above. */
    private const BLANK = '/\.{5,}|…{2,}|\{\{\s*(?:document\.time|asset\.default_location)\s*\}\}/u';

    public const FOOTER_DEFAULTS = ['text' => '', 'show_footer' => true, 'show_pages' => true, 'font_size' => 7, 'alignment' => 'left'];

    public const SIGNATURE_DEFAULTS = ['columns' => 2, 'heading' => '', 'instructions' => '', 'show_name' => true, 'show_date' => true, 'show_line' => true, 'space' => 12, 'show_stamp' => false];

    public static function rules(): array
    {
        $rules = [];
        foreach (['header_config' => self::HEADER_DEFAULTS, 'footer_config' => self::FOOTER_DEFAULTS, 'signature_config' => self::SIGNATURE_DEFAULTS] as $prefix => $defaults) {
            foreach ($defaults as $key => $default) {
                if (is_bool($default)) {
                    $rules[$prefix.'.'.$key] = ['sometimes', 'boolean'];
                }
            }
        }
        foreach (['left_text', 'right_text'] as $key) {
            $rules['header_config.'.$key] = ['nullable', 'string', 'max:1000'];
        }
        foreach (['font_size', 'header_size', 'heading_size'] as $key) {
            $rules['header_config.'.$key] = ['sometimes', 'numeric', 'between:6,30'];
        }
        $rules['header_config.logo_height'] = ['sometimes', 'integer', 'between:15,150'];
        foreach (['top', 'bottom', 'left', 'right'] as $side) {
            $rules['header_config.margin_'.$side] = ['sometimes', 'numeric', 'between:10,60'];
        }
        $rules['header_config.date_calendar'] = ['sometimes', 'in:gregorian,jalali,both'];
        $rules['header_config.date_format'] = ['sometimes', 'in:Y-m-d,Y/m/d,d/m/Y,m/d/Y,d.m.Y'];
        $rules['header_config.color'] = ['sometimes', 'regex:/\A#[0-9a-f]{6}\z/i'];
        $rules['header_config.fields_position'] = ['sometimes', 'in:top,bottom'];
        $rules['header_config.fields'] = ['sometimes', 'array', 'max:'.WorkshopLabelDesign::MAX_FIELDS];
        $rules['header_config.fields.*.key'] = ['required', 'string', 'distinct', 'regex:'.WorkshopLabelDesign::CUSTOM_KEY];
        $rules['header_config.fields.*.label'] = ['required', 'string', 'max:60'];
        $rules['header_config.fields.*.source'] = ['nullable', Rule::in(array_keys(PlaceholderRegistry::fieldSources()))];
        $rules['header_config.fields.*.width'] = ['required', Rule::in(array_keys(WorkshopLabelDesign::WIDTHS))];
        $rules['header_config.fields.*.large'] = ['required', 'boolean'];
        $rules['header_config.fields.*.tall'] = ['required', 'boolean'];
        $rules['header_config.font_family'] = ['sometimes', 'in:'.implode(',', array_keys(DocumentFonts::FAMILIES))];
        $rules['header_config.line_height'] = ['sometimes', 'numeric', 'between:1,2'];
        $rules['header_config.asset_alignment'] = ['sometimes', 'in:start,center,ltr,rtl'];
        $rules['header_config.terms_position'] = ['sometimes', 'in:before_assets,after_assets'];
        $rules['header_config.alignment'] = ['sometimes', 'in:start,left,right,center,justify'];
        $rules['footer_config.font_size'] = ['sometimes', 'numeric', 'between:6,20'];
        $rules['footer_config.alignment'] = ['sometimes', 'in:left,right,center'];
        $rules['signature_config.columns'] = ['sometimes', 'integer', 'between:1,4'];
        $rules['signature_config.space'] = ['sometimes', 'integer', 'between:5,40'];
        $rules['signature_config.heading'] = ['nullable', 'string', 'max:191'];
        $rules['signature_config.instructions'] = ['nullable', 'string', 'max:2000'];
        $rules['signature_config.labels'] = ['sometimes', 'array:employee,it_representative,manager,custom'];
        $rules['signature_config.labels.*'] = ['required', 'string', 'max:100'];

        return $rules;
    }

    /**
     * Printed labels follow the template language, not the language of whoever opens the document.
     */
    public function locale(Document $document): string
    {
        return Helper::mapLegacyLocale(strtolower(substr((string) ($document->templateVersion->snapshot['language'] ?? 'en'), 0, 2)));
    }

    public function isRtl(Document $document): bool
    {
        return in_array($this->locale($document), ['ar-SA', 'fa-IR', 'he-IL'], true);
    }

    /**
     * Persian digits, and slashes because bidi reorders hyphenated dates that follow Persian text.
     */
    public function localizeNumbers(string $value, Document $document): string
    {
        return $this->locale($document) === 'fa-IR'
            ? strtr($value, [' / ' => ' – ', '-' => '/', '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'])
            : $value;
    }

    /**
     * Labels left at their English default are translated; renamed labels are kept.
     */
    public function roleLabel(Document $document, string $role): string
    {
        $key = 'documents.custom.role_'.$role;
        $label = $document->templateVersion->snapshot['signature_config']['labels'][$role] ?? null;

        return $label === null || $label === trans($key, [], 'en-US') ? trans($key, [], $this->locale($document)) : $label;
    }

    public function headerConfig(Document $document): array
    {
        return array_replace(self::HEADER_DEFAULTS, $document->templateVersion->snapshot['header_config'] ?? []);
    }

    public function footerConfig(Document $document): array
    {
        return array_replace(self::FOOTER_DEFAULTS, $document->templateVersion->snapshot['footer_config'] ?? []);
    }

    public function date(mixed $date, array $config): string
    {
        if (! $date) {
            return '';
        }
        $format = $config['date_format'] ?? 'Y-m-d';
        $calendar = $config['date_calendar'] ?? 'both';
        $gregorian = Carbon::parse($date)->format($format);
        $jalali = Jalali::format($date, $format);

        return match ($calendar) {
            'gregorian' => $gregorian,
            'jalali' => $jalali,
            default => $gregorian.' / '.$jalali,
        };
    }

    public function context(Document $document): array
    {
        $context = $document->data ?? [];
        $config = $this->headerConfig($document);
        foreach (self::DEFAULTED as $typed => $key) {
            $context[$key] = ($context['field.'.$typed] ?? '') ?: ($context[$key] ?? '');
        }
        foreach (['document.date', 'checkout.date', 'checkout.expected_return'] as $key) {
            $date = $context[$key] ?? ($key === 'document.date' ? $document->created_at : null);
            if ($date) {
                $context[$key.'_formatted'] = $this->localizeNumbers($this->date($date, $config), $document);
                $context[$key] = $this->localizeNumbers(Carbon::parse($date)->format($config['date_format']), $document);
                $context[$key.'_jalali'] = $this->localizeNumbers(Jalali::format($date, $config['date_format']), $document);
            }
        }

        return $context;
    }

    public function assets(Document $document): array
    {
        return $document->items->values()->map(fn ($item, $index) => [
            'id' => $item->id, 'item_id' => $item->item_id,
            'row' => $this->localizeNumbers((string) ($index + 1), $document),
            'asset_tag' => (string) $item->asset_tag, 'name' => (string) $item->name,
            'model' => (string) $item->model_name, 'manufacturer' => (string) $item->manufacturer_name,
            'serial' => (string) $item->serial, 'status' => (string) $item->status_name,
            'condition' => (string) $item->condition,
            'group' => isset($item->snapshot['is_new']) ? ($item->snapshot['is_new'] ? 'new' : 'held') : '',
        ])->all();
    }

    public function text(?string $text, Document $document, string $format = 'plain'): string
    {
        return app(TemplateService::class)->renderTerms($text, $format, $this->context($document), $this->assets($document));
    }

    public function terms(Document $document): string
    {
        $version = $document->templateVersion;

        return $this->text($version->eula_body, $document, $version->snapshotField('eula_format', 'plain'));
    }

    /**
     * Dotted lines show what was filled in for this document, or stay dotted to write on paper.
     */
    private function headerText(string $side, Document $document, bool $editable): string
    {
        $filled = [];
        $dotted = 0;
        $context = $this->context($document);
        $text = preg_replace_callback(self::BLANK, function (array $blank) use ($side, $context, $editable, &$filled, &$dotted) {
            $source = trim($blank[0], '{} ');
            $typed = array_search($source, self::DEFAULTED, true);
            $key = $typed ?: 'blank_'.$side.'_'.$dotted++;
            $dots = $typed ? str_repeat('.', 20) : $blank[0];
            $value = $context[$typed ? $source : 'field.'.$key] ?? '';
            $token = "\u{E002}".count($filled)."\u{E003}";
            $filled[$token] = '<bdi'.($editable ? ' data-edit="fields['.$key.']" data-blank="'.$dots.'"' : '').'>'.e($value !== '' ? $value : $dots).'</bdi>';

            return $token;
        }, $this->headerConfig($document)[$side]);

        return strtr($this->text($text, $document), $filled);
    }

    public function header(Document $document, bool $pdf = false, bool $editable = false): string
    {
        $config = $this->headerConfig($document);
        if (! $config['show_header']) {
            return '';
        }
        $settings = Setting::getSettings();
        $left = [];
        // The site logo is made for the coloured top bar; paper uses the PDF logo when one is set.
        $logo = $settings->acceptance_pdf_logo ?: $settings->logo;
        $own = app(DocumentImages::class)->bytes($config['logo_image'] ?? null);
        if ($config['show_logo'] && ($own || ($logo && Storage::disk('public')->exists($logo)))) {
            // The PDF header starts 10 mm down and must end above the top margin, or it covers the text.
            $room = ($config['margin_top'] - 11 - ($config['show_company'] || $config['left_text'] ? 6 : 0)) * 72 / 25.4;
            $left[] = $this->image($own ?? Storage::disk('public')->get($logo), $pdf, (int) max(15, min($config['logo_height'], $room)));
        }
        if ($config['show_company']) {
            $left[] = e(($document->data['company.name'] ?? '') ?: $settings->site_name);
        }
        if ($config['left_text']) {
            $left[] = $this->headerText('left_text', $document, $editable);
        }
        $right = [];
        if ($config['show_number']) {
            $right[] = '<b>'.e($document->number).'</b>';
        }
        if ($config['show_date']) {
            $right[] = e($this->localizeNumbers($this->date($document->data['document.date'] ?? $document->created_at, $config), $document));
        }
        if ($config['right_text']) {
            $right[] = $this->headerText('right_text', $document, $editable);
        }

        return '<table width="100%"><tr><td width="50%">'.implode('<br>', $left).'</td><td width="50%" align="'.($this->isRtl($document) ? 'left' : 'right').'">'.implode('<br>', $right).'</td></tr></table>'.($config['show_rule'] ? '<hr>' : '');
    }

    /**
     * @param  bool  $editable  mark the asset table and the empty form fields for the print preview; the agreement is never marked
     */
    public function body(Document $document, bool $pdf = false, bool $editable = false): string
    {
        $version = $document->templateVersion;
        $snapshot = $version->snapshot;
        $config = $this->headerConfig($document);
        $context = $this->context($document);
        $locale = $this->locale($document);
        $html = '';
        if ($config['show_title']) {
            $html .= '<h1 style="color:'.$config['color'].';font-size:'.(float) $config['heading_size'].'pt;">'.$this->text($config['title'] ?: $snapshot['name'], $document).'</h1>';
        }
        if ($config['show_assignee']) {
            $html .= '<table width="100%" cellpadding="4"><tr><td><b>'.e(trans('documents.general.assignee', [], $locale)).':</b> '.e($context['user.name'] ?? '').'</td><td><b>'.e(trans('admin/users/table.employee_num', [], $locale)).':</b> '.e($context['user.employee_id'] ?? '').'</td></tr><tr><td>'.e($context['user.department'] ?? '').'</td><td>'.e($context['user.email'] ?? '').'</td></tr></table>';
        }
        if ($config['fields_position'] === 'top') {
            $html .= $this->fields($document, $config, $context, $editable);
        }
        if (! empty($snapshot['body'])) {
            $html .= '<div>'.app(PlaceholderRenderer::class)->render(app(TemplateService::class)->sanitizeHtml($snapshot['body']), array_map(fn ($v) => e((string) $v), $context), array_map(fn ($row) => array_map(fn ($v) => e($v), $row), $this->assets($document))).'</div>';
        }
        $terms = '';
        if ($version->eula_enabled && $version->eula_body) {
            $terms = '<h2 style="color:'.$config['color'].';font-size:'.(float) $config['heading_size'].'pt;">'.$this->text($version->eula_title, $document).'</h2>'.$this->terms($document);
            if ($config['show_revision'] && $version->eula_version) {
                $terms .= '<p><i>'.e(trans('documents.general.eula_version', [], $locale)).': '.e($version->eula_version).'</i></p>';
            }
            // First letter decides, so Persian terms read correctly in a template still marked English.
            preg_match('/\p{L}/u', strip_tags($terms), $letter);
            $rtlTerms = $letter ? Helper::hasRtl($letter[0]) : $this->isRtl($document);
            $align = $config['alignment'] === 'start' && $rtlTerms !== $this->isRtl($document) ? ' style="text-align:'.($rtlTerms ? 'right' : 'left').';"' : '';
            $terms = '<div dir="'.($rtlTerms ? 'rtl' : 'ltr').'"'.$align.'>'.$terms.'</div>';
        }
        if ($config['terms_position'] === 'before_assets') {
            $html .= $terms;
        }
        if ($config['show_assets']) {
            $columns = $snapshot['asset_columns'] ?? app(TemplateService::class)->defaultAssetColumns();
            // "ltr" and "rtl" fix the column order whatever the document language is.
            $direction = $config['asset_alignment'];
            $reverse = in_array($direction, ['ltr', 'rtl'], true) && ($direction === 'rtl') !== $this->isRtl($document);
            if ($reverse) {
                $columns = array_reverse($columns);
            }
            $align = ['center' => 'center', 'ltr' => 'left', 'rtl' => 'right'][$direction] ?? null;
            $align = $align ? ' align="'.$align.'" style="text-align:'.$align.';"' : '';
            $html .= '<table width="100%" border="0.5" cellpadding="4"><thead><tr>';
            $weights = array_map(fn (string $column) => ['row' => 0.55, 'serial' => 1.4][$column] ?? 1, array_combine($columns, $columns));
            $width = fn (string $column) => round(100 * $weights[$column] / array_sum($weights), 2);
            foreach ($columns as $column) {
                $html .= '<th width="'.$width($column).'%"'.$align.'><b>'.e(trans('documents.columns.'.$column, [], $locale)).'</b></th>';
            }
            $html .= '</tr></thead><tbody>';
            $group = '';
            foreach ($this->assets($document) as $row) {
                if ($row['group'] !== $group) {
                    $group = $row['group'];
                    $html .= '<tr><td colspan="'.count($columns).'" width="100%"><b>'.e(trans('documents.general.group_'.$group, [], $locale)).'</b></td></tr>';
                }
                $html .= '<tr>';
                foreach ($columns as $index => $column) {
                    $pick = $editable && $index === 0 && $document->items->count() > 1
                        ? '<input type="checkbox" class="screen-only" form="document-edit" name="asset_ids[]" value="'.(int) $row['item_id'].'" checked aria-label="'.e(trans('documents.general.keep_asset', ['tag' => $row['asset_tag']])).'"> ' : '';
                    $edit = $editable && isset(DocumentItem::EDITABLE[$column]) ? ' data-edit="items['.(int) $row['id'].']['.$column.']"' : '';
                    $html .= '<td width="'.$width($column).'%"'.$align.'>'.$pick.'<bdi'.$edit.'>'.e($row[$column] ?? '').'</bdi></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        }
        if ($config['terms_position'] === 'after_assets') {
            $html .= $terms;
        }
        if ($config['show_notes'] && $document->notes) {
            $html .= '<h3>'.e(trans('documents.general.notes', [], $locale)).'</h3><p>'.nl2br(e($document->notes)).'</p>';
        }
        if ($config['fields_position'] === 'bottom') {
            $html .= $this->fields($document, $config, $context, $editable);
        }
        $html .= $this->signatures($document, $pdf);
        if ($config['show_provenance']) {
            $html .= '<p style="font-size:7pt;">'.e(trans('documents.general.template', [], $locale)).': '.e($snapshot['name'] ?? '').' — '.$this->localizeNumbers('v'.(int) $version->version, $document).' | '.e($context['document.date_formatted'] ?? '').'</p>';
        }

        return $html;
    }

    /**
     * Header and body for the editable print preview. Person and first-asset values, also those inside the
     * agreement, are wrapped so the page can update them while someone types.
     *
     * @return array{header: string, body: string}
     */
    public function editablePreview(Document $document): array
    {
        $marked = clone $document;
        $data = $marked->data ?? [];
        $wrapped = [];
        foreach ($data as $key => $value) {
            if ($value !== '' && $value !== null && preg_match('/\A(user\.\w+|asset\.\w+|document\.time)\z/', $key)) {
                // Private-use characters: they are no letters, so they do not affect the text direction.
                $token = "\u{E000}".count($wrapped)."\u{E001}";
                $wrapped[$token] = '<bdi data-live="'.$key.'">'.e((string) $value).'</bdi>';
                $data[$key] = $token;
            }
        }
        $marked->data = $data;

        return array_map(fn (string $html) => strtr($html, $wrapped), [
            'header' => $this->header($marked, editable: true),
            'body' => $this->body($marked, editable: true),
        ]);
    }

    /**
     * Dotted lines in the header and template fields without a source: filled in on the document page, or by hand on paper.
     *
     * @return array<string, string> label by the key the value has in the document data
     */
    public function emptyFields(Document $document): array
    {
        $config = $this->headerConfig($document);
        $blanks = [];
        foreach (['left_text', 'right_text'] as $side) {
            $dotted = 0;
            preg_match_all(self::BLANK, (string) $config[$side], $found, PREG_OFFSET_CAPTURE);
            foreach ($found[0] as [$blank, $offset]) {
                $key = array_search(trim($blank, '{} '), self::DEFAULTED, true) ?: 'blank_'.$side.'_'.$dotted++;
                $before = preg_replace([self::BLANK, '/\{\{.*?\}\}/'], '', substr($config[$side], 0, $offset));
                $label = trim(Str::afterLast($before, "\n"), " :\t\r");
                $blanks['field.'.$key] = $label !== '' ? $label : trans('documents.custom.fields').' '.(count($blanks) + 1);
            }
        }

        return $blanks + collect($config['fields'])->filter(fn (array $field) => empty($field['source']))
            ->mapWithKeys(fn (array $field) => ['field.'.$field['key'] => $field['label']])->all();
    }

    private function fields(Document $document, array $config, array $context, bool $editable): string
    {
        $html = '';
        $border = 'border:0.5px solid '.$config['color'].';';
        $design = ['fields' => array_map(fn (array $field) => $field + ['visible' => true], $config['fields'])];
        foreach (WorkshopLabelDesign::rows($design, '') as $row) {
            $html .= '<table width="100%" cellpadding="4" nobr="true"><tr>';
            foreach ($row['cells'] as $cell) {
                $edit = $editable && empty($cell['source']) ? ' data-edit="fields['.e($cell['key']).']"' : '';
                $size = (float) $config['font_size'] * ($cell['large'] ? 1.5 : 1);
                $html .= '<td width="'.$cell['percent'].'%" style="'.$border.'"><span style="font-size:'.round($config['font_size'] * 0.85, 2).'pt;">'.e($cell['label']).'</span><br>'
                    .'<span style="font-size:'.$size.'pt;'.($cell['large'] ? 'font-weight:bold;' : '').'"><bdi'.$edit.'>'.nl2br(e($context[($cell['source'] ?? '') ?: 'field.'.$cell['key']] ?? '')).'</bdi>&nbsp;</span>'
                    .($cell['tall'] ? '<br><br><br>' : '').'</td>';
            }
            $html .= '</tr></table>';
        }

        return $html === '' ? '' : $html.'<br>';
    }

    public function signatures(Document $document, bool $pdf = false): string
    {
        $config = array_replace(self::SIGNATURE_DEFAULTS, $document->templateVersion->snapshot['signature_config'] ?? []);
        $html = $config['heading'] ? '<h3>'.$this->text($config['heading'], $document).'</h3>' : '';
        $html .= $config['instructions'] ? '<p>'.$this->text($config['instructions'], $document).'</p>' : '';
        $signatures = $document->signatures->keyBy('role');
        $locale = $this->locale($document);
        $allRoles = $config['roles'] ?? ['employee', 'it_representative'];
        // The company stamps on its own side: IT, else the first signer who is not the employee.
        $others = array_values(array_diff($allRoles, ['employee']));
        $stampRole = in_array('it_representative', $allRoles, true) ? 'it_representative' : ($others[0] ?? $allRoles[0] ?? null);
        $stamp = $config['show_stamp'] ? app(DocumentImages::class)->bytes($config['stamp'] ?? null) : null;
        foreach (array_chunk($allRoles, (int) $config['columns']) as $roles) {
            $html .= '<table class="signature-block" width="100%" cellpadding="6" nobr="true"><tr>';
            foreach ($roles as $role) {
                $signature = $signatures[$role] ?? null;
                $label = $this->roleLabel($document, $role);
                $html .= '<td width="'.(100 / (int) $config['columns']).'%"><b>'.e($label).'</b><br>';
                if ($signature?->signature_filename && Storage::exists($signature->signature_filename)) {
                    $html .= $this->image(Storage::get($signature->signature_filename), $pdf, 36).'<br>';
                } else {
                    $html .= '<div style="height:'.(int) $config['space'].'mm;">'.str_repeat('<br>', max(1, (int) ($config['space'] / 5))).'</div>';
                }
                if ($stamp && $role === $stampRole) {
                    $html .= $this->image($stamp, $pdf, 60).'<br>';
                }
                if ($config['show_line']) {
                    $html .= '____________________<br>';
                }
                if ($config['show_name']) {
                    $html .= e(trans('general.name', [], $locale)).': '.e($signature?->signer_name ?? ($role === 'employee' ? ($document->data['user.name'] ?? '') : '')).'<br>';
                }
                if ($config['show_date']) {
                    $html .= e(trans('general.date', [], $locale)).': '.e($signature?->signed_at ? $this->localizeNumbers($this->date($signature->signed_at, $this->headerConfig($document)), $document) : '________________').'<br>';
                }
                if ($signature?->method === 'printed') {
                    $html .= '<i>'.e(trans('documents.general.printed', [], $locale)).'</i>';
                }
                $html .= '</td>';
            }
            $html .= '</tr></table>';
        }

        return $html;
    }

    private function image(string $bytes, bool $pdf, int $height): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return '';
        }

        return '<img alt="" src="'.($pdf ? '@' : 'data:'.$mime.';base64,').base64_encode($bytes).'" '.($pdf ? 'height="'.$height.'"' : 'style="height:'.$height.'pt"').'>';
    }
}
