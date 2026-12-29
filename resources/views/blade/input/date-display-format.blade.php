@php
    $formats = [
        'Y-m-d',
        'D M d, Y',
        'M j, Y',
        'd M, Y',
        'm/d/Y',
        'n/d/y',
        'd/m/Y',
        'd.m.Y',
        'Y.m.d.',
        'jalali Y/m/d',
        'jalali j F Y',
        'jalali Y/m/d + Y/m/d',
        'jalali j F Y + Y/m/d',
    ];

    foreach ($formats as $format) {
        $date_display_formats[$format] = \App\Support\Jalali\Jalali::display(now(), $format)
            .match (true) {
                \App\Support\Jalali\Jalali::showsBoth($format) => ' – '.trans('general.jalali_and_gregorian'),
                \App\Support\Jalali\Jalali::isJalaliFormat($format) => ' – '.trans('documents.custom.jalali'),
                default => '',
            };
    }
@endphp

<x-input.select {{ $attributes }}>
    @foreach($date_display_formats as $format => $date_display_format)
        <option
            value="{{ $format }}"
            @selected($selected == $format)
            role="option"
        >
            {{ $date_display_format }}
        </option>
    @endforeach
</x-input.select>
