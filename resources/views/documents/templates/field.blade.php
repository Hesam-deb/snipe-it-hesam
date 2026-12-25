@php
    $name = 'header_config[fields]['.$field['key'].']';
    $design = 'documents.workshop.design.';
@endphp
<tr data-key="{{ $field['key'] }}">
    <td class="text-nowrap">
        <input type="hidden" name="{{ $name }}[key]" value="{{ $field['key'] }}">
        <button type="button" class="btn btn-xs btn-default" data-move="up" title="{{ trans($design.'move_up') }}" aria-label="{{ trans($design.'move_up') }}">&uarr;</button>
        <button type="button" class="btn btn-xs btn-default" data-move="down" title="{{ trans($design.'move_down') }}" aria-label="{{ trans($design.'move_down') }}">&darr;</button>
    </td>
    <td><input type="text" class="form-control input-sm" dir="auto" maxlength="60" required name="{{ $name }}[label]" value="{{ $field['label'] ?? '' }}" data-preview-default="{{ trans($design.'custom') }}" aria-label="{{ trans($design.'label') }}"></td>
    <td>
        <select class="form-control input-sm" name="{{ $name }}[source]" aria-label="{{ trans('documents.custom.field_source') }}">
            <option value="">{{ trans('documents.custom.field_empty') }}</option>
            @foreach (\App\Services\Documents\PlaceholderRegistry::fieldSources() as $key => $description)
                <option value="{{ $key }}" @selected(($field['source'] ?? '') === $key)>{{ $description }}</option>
            @endforeach
        </select>
    </td>
    <td>
        <select class="form-control input-sm" name="{{ $name }}[width]" aria-label="{{ trans($design.'width') }}">
            @foreach (array_keys(\App\Services\Documents\WorkshopLabelDesign::WIDTHS) as $width)
                <option value="{{ $width }}" @selected(($field['width'] ?? 'third') === $width)>{{ trans($design.$width) }}</option>
            @endforeach
        </select>
    </td>
    @foreach (['large', 'tall'] as $flag)
        <td class="text-center">
            <input type="hidden" name="{{ $name }}[{{ $flag }}]" value="0">
            <input type="checkbox" name="{{ $name }}[{{ $flag }}]" value="1" @checked($field[$flag] ?? false) aria-label="{{ trans($design.$flag) }}">
        </td>
    @endforeach
    <td><button type="button" class="btn btn-xs btn-danger" data-remove title="{{ trans($design.'remove') }}" aria-label="{{ trans($design.'remove') }}">&times;</button></td>
</tr>
