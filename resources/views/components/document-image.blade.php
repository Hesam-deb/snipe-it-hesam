@props(['name', 'current' => null])
<div class="form-group">
    <label for="{{ $name }}">{{ trans('documents.custom.'.$name) }}</label>
    <input id="{{ $name }}" type="file" name="{{ $name }}" accept=".png,.jpg,.jpeg">
    <p class="help-block">{{ trans('documents.custom.image_help') }}</p>
    @if ($current['name'] ?? null)
        <p>{{ trans('documents.custom.image_current') }}: <bdi>{{ $current['name'] }}</bdi></p>
        <label class="document-checkbox"><input type="checkbox" name="remove_{{ $name }}" value="1"> {{ trans('documents.custom.image_remove') }}</label>
    @endif
    <x-form.error :name="$name" />
</div>
