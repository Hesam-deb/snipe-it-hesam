@php
    $isCustom = ! isset(\App\Services\Documents\WorkshopLabelDesign::FIELDS[$field['key']]);
    $standardName = $isCustom ? trans('documents.workshop.design.custom') : trans('documents.workshop.'.$field['key'], [], $design['language']);
    $standardNames = $isCustom ? [] : \App\Services\Documents\WorkshopLabelDesign::standardNames($field['key']);
    $name = 'fields['.$field['key'].']';
@endphp
<tr data-key="{{ $field['key'] }}">
    <td class="text-nowrap">
        <input type="hidden" name="{{ $name }}[key]" value="{{ $field['key'] }}">
        <button type="button" class="btn btn-xs btn-default" data-move="up" title="{{ trans('documents.workshop.design.move_up') }}" aria-label="{{ trans('documents.workshop.design.move_up') }}: {{ $standardName }}">&uarr;</button>
        <button type="button" class="btn btn-xs btn-default" data-move="down" title="{{ trans('documents.workshop.design.move_down') }}" aria-label="{{ trans('documents.workshop.design.move_down') }}: {{ $standardName }}">&darr;</button>
    </td>
    @foreach (['visible' => 'show', 'large' => 'large', 'tall' => 'tall'] as $flag => $text)
        @if ($flag === 'large')
            <td><input type="text" class="form-control input-sm" dir="auto" maxlength="60" name="{{ $name }}[label]" value="{{ $field['label'] ?? $standardNames[$design['language']] ?? '' }}" data-standard="{{ json_encode($standardNames) }}" placeholder="{{ $standardName }}" aria-label="{{ trans('documents.workshop.design.label') }}: {{ $standardName }}"></td>
            <td>
                <select class="form-control input-sm" name="{{ $name }}[width]" aria-label="{{ trans('documents.workshop.design.width') }}: {{ $standardName }}">
                    @foreach (array_keys(\App\Services\Documents\WorkshopLabelDesign::WIDTHS) as $width)
                        <option value="{{ $width }}" @selected($field['width'] === $width)>{{ trans('documents.workshop.design.'.$width) }}</option>
                    @endforeach
                </select>
            </td>
        @endif
        <td class="text-center">
            <input type="hidden" name="{{ $name }}[{{ $flag }}]" value="0">
            <input type="checkbox" name="{{ $name }}[{{ $flag }}]" value="1" @checked($field[$flag]) aria-label="{{ trans('documents.workshop.design.'.$text) }}: {{ $standardName }}">
        </td>
    @endforeach
    <td>
        @if ($isCustom)
            <button type="button" class="btn btn-xs btn-danger" data-remove title="{{ trans('documents.workshop.design.remove') }}" aria-label="{{ trans('documents.workshop.design.remove') }}">&times;</button>
        @endif
    </td>
</tr>
