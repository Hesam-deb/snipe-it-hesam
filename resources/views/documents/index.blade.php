@extends('layouts/default')

@section('title')
    {{ trans('documents.general.documents') }}
    @parent
@stop

@section('header_right')
    @can('create', \App\Models\Document::class)
        <a href="{{ route('documents.create') }}" class="btn btn-theme"><x-icon type="plus" /> {{ trans('documents.general.create') }}</a>
    @endcan
@stop

@section('content')
    <div class="nav-tabs-custom">
        <ul class="nav nav-tabs">
            @foreach (['' => 'all', 'open' => 'needs_signature', 'signed' => 'signed', 'cancelled' => 'cancelled'] as $value => $label)
                <li @class(['active' => (string) request('status') === $value])>
                    <a href="{{ route('documents.index', array_filter(['status' => $value, 'search' => request('search')])) }}" @if ((string) request('status') === $value) aria-current="page" @endif>
                        {{ trans('documents.filters.'.$label) }} <span class="badge">{{ $counts[$label] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="tab-content" style="clear: both;">
            <form method="GET" action="{{ route('documents.index') }}" style="max-width: 460px; margin-bottom: 16px;">
                @if (request()->filled('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                <div class="input-group">
                    <input name="search" type="search" class="form-control" value="{{ request('search') }}" aria-label="{{ trans('documents.general.search') }}" placeholder="{{ trans('documents.general.search') }}">
                    <span class="input-group-btn"><button class="btn btn-default" type="submit"><x-icon type="search" /> {{ trans('general.search') }}</button></span>
                </div>
            </form>
            @if ($documents->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>{{ trans('documents.general.document') }}</th>
                                <th>{{ trans('documents.general.assignee') }}</th>
                                <th>{{ trans('documents.general.assets') }}</th>
                                <th>{{ trans('documents.general.status') }}</th>
                                <th>{{ trans('documents.general.signatures') }}</th>
                                <th>{{ trans('general.created_at') }}</th>
                                <th><span class="sr-only">{{ trans('general.action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($documents as $document)
                                @php
                                    $roles = $document->templateVersion?->snapshotField('signature_config.roles', []) ?? [];
                                    $signed = $document->signatures->whereNotNull('signed_at')->whereIn('role', $roles)->count();
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('documents.show', $document) }}"><strong>{{ $document->number }}</strong></a>
                                        <div class="text-muted small">{{ $document->templateVersion?->snapshotField('name') }}</div>
                                    </td>
                                    <td>
                                        @if ($document->assignedTo)
                                            <a href="{{ route('users.show', $document->assignedTo) }}">{{ $document->assignedTo->present()->fullName }}</a>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $document->items->first()?->asset_tag }}
                                        @if ($document->items->count() > 1)
                                            <span class="text-muted">+{{ $document->items->count() - 1 }}</span>
                                        @endif
                                    </td>
                                    <td><x-document-status :status="$document->status" :expired="(bool) $document->replaced_by_id" /></td>
                                    <td><bdi dir="ltr">{{ $signed }} / {{ count($roles) }}</bdi></td>
                                    <td>{{ Helper::getFormattedDateObject($document->created_at, 'date', false) }}</td>
                                    <td class="text-right">
                                        @can('download', $document)
                                            @if ($document->pdf_path)
                                                <a class="btn btn-sm btn-default" href="{{ route('documents.pdf', ['document' => $document, 'inline' => 1]) }}" target="_blank" rel="noopener">
                                                    <i class="fa fa-print" aria-hidden="true"></i> {{ trans('documents.general.print_pdf') }}</a>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $documents->links() }}
            @else
                <p>{{ trans(request()->filled('search') || request()->filled('status') ? 'documents.general.no_matches' : 'documents.general.no_documents') }}</p>
            @endif
        </div>
    </div>
@stop
