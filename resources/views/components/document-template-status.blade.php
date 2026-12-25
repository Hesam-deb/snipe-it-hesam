@props(['item', 'changed'])
@if (! $item->active)
    <span class="label label-default">{{ trans('documents.general.inactive') }}</span>
@endif
@if (! $item->currentVersion)
    <span class="label label-warning">{{ trans('documents.general.never_published') }}</span>
@else
    <span class="label label-success">{{ trans('documents.general.published_version', ['version' => $item->currentVersion->version]) }}</span>
    @if ($changed)
        <span class="label label-warning">{{ trans('documents.general.unpublished_changes') }}</span>
    @endif
@endif
