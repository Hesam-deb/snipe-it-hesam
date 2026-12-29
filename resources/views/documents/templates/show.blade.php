@extends('layouts/default')

@section('title')
    {{ $item->name }}
    @parent
@stop

@section('header_right')
    @can('update', $item)
        <a href="{{ route('documents.templates.edit', $item) }}" class="btn btn-warning"><x-icon type="edit" /> {{ trans('button.edit') }}</a>
    @endcan
    <a href="{{ route('documents.templates.preview', $item) }}" class="btn btn-default" target="_blank" rel="noopener"><i class="fa fa-print" aria-hidden="true"></i> {{ trans('documents.general.preview') }}</a>
@stop

@section('content')
    <div class="row">
        <div class="col-md-5 col-md-push-7">
            <div class="box box-default">
                <div class="box-body">
                    <p><x-document-template-status :$item :$changed /></p>
                    <p class="text-muted">
                        {{ trans('documents.types.'.$item->type) }} · {{ $item->page_size }} · {{ trans('documents.general.'.($item->orientation === 'L' ? 'landscape' : 'portrait')) }}
                    </p>
                    @can('update', $item)
                        @if ($changed)
                            <p>{{ trans('documents.general.publish_help') }}</p>
                            <form method="POST" action="{{ route('documents.templates.publish', $item) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary">{{ trans('documents.general.publish') }}</button>
                                @foreach (['eula_title', 'eula_body', 'eula_version'] as $field)
                                    <x-form.error :name="$field" />
                                @endforeach
                            </form>
                        @endif
                    @endcan
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">{{ trans('documents.general.versions') }}</h3></div>
                <div class="box-body">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>{{ trans('documents.general.version') }}</th>
                                <th>{{ trans('documents.general.published_by') }}</th>
                                <th>{{ trans('documents.general.published_at') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($versions as $version)
                                <tr>
                                    <td>v{{ $version->version }}</td>
                                    <td>{{ $version->publishedBy?->present()->fullName ?? '—' }}</td>
                                    <td>{{ Helper::getFormattedDateObject($version->created_at, 'datetime', false) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3">{{ trans('documents.general.no_versions') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @can('delete', $item)
                <form id="delete-template" method="POST" action="{{ route('documents.templates.destroy', $item) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm"><x-icon type="delete" /> {{ trans('general.delete') }}</button>
                </form>
            @endcan
        </div>
        <div class="col-md-7 col-md-pull-5">
            <x-document-preview :url="route('documents.templates.preview', ['template' => $item, 'web' => 1])" />
        </div>
    </div>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        $('#delete-template').on('submit', function () {
            return confirm(@json(trans('general.confirm_delete')));
        });
    </script>
@stop
