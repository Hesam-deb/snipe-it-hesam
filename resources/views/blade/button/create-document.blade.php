@props(['user', 'asset' => null, 'wide' => false])

@can('create', \App\Models\Document::class)
    <a href="{{ route('documents.create', array_filter(['assigned_to_id' => $user->id, 'asset_id' => $asset?->id])) }}" class="btn btn-sm btn-theme hidden-print" data-tooltip="true" data-placement="top" data-title="{{ trans('documents.general.create') }}">
        <i class="fa fa-file-signature fa-fw" aria-hidden="true"></i>
        <span @class(['sr-only' => ! $wide])>{{ trans('documents.general.create') }}</span>
    </a>
@endcan
