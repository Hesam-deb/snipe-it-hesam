<?php

namespace App\Services\Documents;

use App\Helpers\Helper;
use App\Models\Maintenance;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Jalali\Jalali;
use Carbon\Carbon;

/**
 * The editable design of the workshop label: which fields it prints, in what order, and how they look.
 */
class WorkshopLabelDesign
{
    /** Paper width and height in mm, and text size in pt. */
    public const SIZES = [
        'a5-landscape' => [210, 148, 10.5],
        'a5-portrait' => [148, 210, 10.5],
        'a6' => [148, 105, 8], // landscape; the key stays so saved designs keep it
        'a6-portrait' => [105, 148, 8],
        'a4-a6' => [297, 210, 8],
        'a4-a6-portrait' => [210, 297, 8],
    ];

    /** A4 sheets that hold four copies of a smaller label, to cut apart. */
    public const CUT_SHEETS = ['a4-a6' => 'a6', 'a4-a6-portrait' => 'a6-portrait'];

    /** The original paper form. It has a fixed layout, so the design does not apply to it. */
    public const LEGACY = [210, 297, 11];

    /** Share of a 12-column row, and the share on portrait paper. */
    public const WIDTHS = ['quarter' => [3, 6], 'third' => [4, 4], 'half' => [6, 12], 'full' => [12, 12]];

    public const LANGUAGES = ['fa-IR', 'en-US'];

    /** Which way the asset section runs. "auto" follows the label language. */
    public const LAYOUTS = ['auto', 'center', 'ltr', 'rtl'];

    public const DATE_TYPES = ['gregorian', 'jalali', 'both'];

    /** The label is printed by the browser, so all but "custom" use a font of the computer that prints it. */
    public const FONTS = [
        'dejavusans' => "'DejaVu Sans', Tahoma, Arial, sans-serif",
        'dejavuserif' => "'DejaVu Serif', 'Times New Roman', serif",
        'dejavusansmono' => "'DejaVu Sans Mono', 'Courier New', monospace",
        'custom' => 'DocumentCustom, Tahoma, Arial, sans-serif',
    ];

    public const MAX_FIELDS = 24;

    public const CUSTOM_KEY = '/\Acustom_[1-9][0-9]{0,2}\z/';

    /** width, visible, large text, tall box */
    public const FIELDS = [
        'asset_tag' => ['third', true, true, false],
        'model' => ['third', true, false, false],
        'belongs_to' => ['third', true, false, false],
        'sent_to' => ['quarter', true, false, false],
        'sent_at' => ['quarter', true, false, false],
        'sender' => ['quarter', true, false, false],
        'contact_phone' => ['quarter', true, false, false],
        'fault' => ['half', true, false, true],
        'workshop_notes' => ['half', true, false, true],
        'serial' => ['third', false, false, false],
        'maintenance_type' => ['third', false, false, false],
        'expected_return' => ['third', false, false, false],
        'department' => ['third', false, false, false],
        'location' => ['third', false, false, false],
        'supplier_address' => ['half', false, false, false],
    ];

    public static function current(): array
    {
        return self::normalize(json_decode((string) Setting::getSettings()?->workshop_label_design, true) ?: []);
    }

    /**
     * Fills gaps with defaults, so a design saved by an older version, or a rejected form, still renders.
     */
    public static function normalize(array $input): array
    {
        $text = fn (mixed $value) => is_string($value) && trim($value) !== '' ? trim($value) : null;
        $oneOf = fn (mixed $value, array $allowed, string $default) => in_array($value, $allowed, true) ? $value : $default;
        $flag = fn (array $from, string $name, bool $default) => array_key_exists($name, $from) ? filter_var($from[$name], FILTER_VALIDATE_BOOLEAN) : $default;

        $language = $oneOf($input['language'] ?? null, self::LANGUAGES, Setting::getSettings()?->locale === 'fa-IR' ? 'fa-IR' : 'en-US');
        // The form shows the standard names as text. Left alone they are not stored, so they keep following the language.
        $renamed = fn (mixed $value, string $key) => $text($value) === self::standardNames($key)[$language] ? null : $text($value);

        $fields = [];
        foreach (is_array($input['fields'] ?? null) ? $input['fields'] : [] as $field) {
            $key = is_array($field) && is_string($field['key'] ?? null) ? $field['key'] : '';
            if (isset($fields[$key]) || ! self::isKey($key)) {
                continue;
            }
            [$width, $visible, $large, $tall] = self::FIELDS[$key] ?? ['third', true, false, false];
            $fields[$key] = [
                'key' => $key,
                'label' => $renamed($field['label'] ?? null, $key),
                'width' => $oneOf($field['width'] ?? null, array_keys(self::WIDTHS), $width),
                'visible' => $flag($field, 'visible', $visible),
                'large' => $flag($field, 'large', $large),
                'tall' => $flag($field, 'tall', $tall),
            ];
        }
        $customized = $fields !== [];
        foreach (self::FIELDS as $key => [$width, $visible, $large, $tall]) {
            $fields[$key] ??= ['key' => $key, 'label' => null, 'width' => $width, 'visible' => $visible && ! $customized, 'large' => $large, 'tall' => $tall];
        }

        $font = is_array($input['custom_font'] ?? null) ? $input['custom_font'] : [];

        return [
            'language' => $language,
            'date_type' => $oneOf($input['date_type'] ?? null, self::DATE_TYPES, $language === 'fa-IR' ? 'jalali' : 'gregorian'),
            'font_family' => $oneOf($input['font_family'] ?? null, array_keys(self::FONTS), 'dejavusans'),
            'custom_font' => is_string($font['directory'] ?? null) && is_string($font['name'] ?? null) ? ['directory' => $font['directory'], 'name' => $font['name']] : null,
            'title' => $renamed($input['title'] ?? null, 'title'),
            'show_logo' => $flag($input, 'show_logo', true),
            'layout' => $oneOf($input['layout'] ?? null, self::LAYOUTS, 'auto'),
            'default_size' => $oneOf($input['default_size'] ?? null, array_keys(self::SIZES), 'a5-landscape'),
            'text_scale' => max(80, min(130, is_numeric($input['text_scale'] ?? null) ? (int) $input['text_scale'] : 100)),
            'color' => is_string($input['color'] ?? null) && preg_match('/\A#[0-9a-f]{6}\z/i', $input['color']) ? $input['color'] : '#000000',
            'fields' => array_values($fields),
        ];
    }

    /**
     * @return array<string, string> the standard name of a field, or of the title, in every label language
     */
    public static function standardNames(string $key): array
    {
        return array_combine(self::LANGUAGES, array_map(fn (string $language) => trans('documents.workshop.'.$key, [], $language), self::LANGUAGES));
    }

    public static function isKey(string $key): bool
    {
        return isset(self::FIELDS[$key]) || preg_match(self::CUSTOM_KEY, $key) === 1;
    }

    /**
     * Visible fields packed into printed rows. Cells share the whole row, so a short row leaves no gap.
     *
     * @return list<array{tall: bool, cells: list<array{key: string, label: ?string, large: bool, percent: float}>}>
     */
    public static function rows(array $design, string $size): array
    {
        $rows = [];
        $used = 12;
        foreach ($design['fields'] as $field) {
            if (! $field['visible']) {
                continue;
            }
            $span = self::WIDTHS[$field['width']][str_ends_with($size, '-portrait') ? 1 : 0];
            if ($used + $span > 12) {
                $rows[] = [];
                $used = 0;
            }
            $rows[array_key_last($rows)][] = $field + ['span' => $span];
            $used += $span;
        }

        return array_map(function (array $cells) {
            $total = array_sum(array_column($cells, 'span'));

            return [
                'tall' => in_array(true, array_column($cells, 'tall'), true),
                'cells' => array_map(fn (array $cell) => $cell + ['percent' => round(100 * $cell['span'] / $total, 3)], $cells),
            ];
        }, $rows);
    }

    /**
     * @return array<string, ?string>
     */
    public static function values(Maintenance $maintenance, string $language, string $dateType): array
    {
        $asset = $maintenance->asset;
        $sender = $maintenance->responsibleParty ?? $maintenance->adminuser;

        return [
            'asset_tag' => $asset?->asset_tag,
            'model' => $asset?->model?->name,
            'serial' => $asset?->serial,
            'belongs_to' => $maintenance->checkedOutTo?->display_name,
            'sent_to' => $maintenance->supplier?->name,
            'sent_at' => self::date($maintenance->sent_at, $language, $dateType),
            'expected_return' => self::date($maintenance->expected_completion_date, $language, $dateType),
            'sender' => $sender?->display_name,
            'contact_phone' => $sender?->phone ?: $sender?->mobile,
            'maintenance_type' => $maintenance->maintenanceType?->name,
            'department' => $maintenance->checkedOutTo instanceof User ? $maintenance->checkedOutTo->department?->name : null,
            'location' => ($asset?->defaultLoc ?? $asset?->location)?->name,
            'supplier_address' => self::address($maintenance->supplier),
            'fault' => $maintenance->name,
            'fault_notes' => $maintenance->notes,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sampleValues(string $language, string $dateType): array
    {
        $sample = fn (string $key) => trans('documents.workshop.sample.'.$key, [], $language);

        return [
            'asset_tag' => 'IT-01234', 'model' => 'Latitude 7450', 'serial' => 'ABC1234567',
            'belongs_to' => $sample('person'), 'sent_to' => $sample('workshop'), 'sender' => $sample('sender'),
            'sent_at' => self::date(now(), $language, $dateType), 'expected_return' => self::date(now()->addWeek(), $language, $dateType),
            'contact_phone' => '555-0100', 'maintenance_type' => $sample('type'),
            'fault' => $sample('fault'), 'fault_notes' => $sample('fault_notes'),
            'department' => $sample('department'), 'location' => $sample('location'), 'supplier_address' => $sample('address'),
        ];
    }

    private static function address(?Supplier $supplier): ?string
    {
        return $supplier ? implode(', ', array_filter([$supplier->address, $supplier->address2, $supplier->city, $supplier->state, $supplier->zip])) : null;
    }

    /**
     * Gregorian dates use the date format from the site settings, unless that one is Jalali.
     */
    private static function date(mixed $date, string $language, string $type): string
    {
        if (! $date) {
            return '';
        }
        $gregorian = Jalali::isJalaliFormat(Setting::getSettings()->date_display_format)
            ? Carbon::parse($date)->format('Y-m-d')
            : (string) Helper::getFormattedDateObject($date, 'date', false);
        $jalali = Jalali::format($date, 'Y/m/d');
        $text = match ($type) {
            'gregorian' => $gregorian,
            'jalali' => $jalali,
            default => $gregorian.' – '.$jalali,
        };

        return $language === 'fa-IR'
            ? strtr($text, ['-' => '/', '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'])
            : $text;
    }
}
