@extends('layouts/default')

@section('title')
    {{ trans('documents.general.templates') }}
    @parent
@stop

@section('header_right')
    @can('create', \App\Models\DocumentTemplate::class)
        <a href="{{ route('documents.templates.create') }}" class="btn btn-theme"><x-icon type="plus" /> {{ trans('documents.general.create_template') }}</a>
    @endcan
@stop

@section('content')
    <div class="box box-default">
        <div class="box-body">
            @if ($templates->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>{{ trans('general.name') }}</th>
                                <th>{{ trans('documents.general.status') }}</th>
                                <th>{{ trans('documents.general.type') }}</th>
                                <th>{{ trans('general.language') }}</th>
                                <th><span class="sr-only">{{ trans('general.action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($templates as $template)
                                <tr>
                                    <td><a href="{{ route('documents.templates.show', $template) }}"><strong>{{ $template->name }}</strong></a></td>
                                    <td><x-document-template-status :item="$template" :changed="$service->hasUnpublishedChanges($template)" /></td>
                                    <td>{{ trans('documents.types.'.$template->type) }}</td>
                                    <td>{{ ['en' => 'English', 'fa' => 'فارسی'][strtolower($template->language)] ?? $template->language }}</td>
                                    <td class="text-right">
                                        @can('update', $template)
                                            <a href="{{ route('documents.templates.edit', $template) }}" class="btn btn-sm btn-warning"><x-icon type="edit" /> {{ trans('button.edit') }}</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>{{ trans('documents.general.no_templates') }}</p>
            @endif
        </div>
    </div>
@stop
