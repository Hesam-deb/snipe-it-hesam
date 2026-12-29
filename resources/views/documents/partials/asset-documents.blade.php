@php
    $assetDocuments = \App\Models\Document::forAsset($asset->id)
        ->with(['assignedTo', 'templateVersion.template'])
        ->orderByDesc('id')
        ->get();
@endphp

@if ($asset->checkedOutToUser() && $asset->assignedTo)
    <p><x-button.create-document :user="$asset->assignedTo" :asset="$asset" :wide="true"/></p>
@endif
<div class="table-responsive">
    <table class="table table-hover">
        <thead>
            <tr>
                <th>{{ trans('documents.general.number') }}</th>
                <th>{{ trans('documents.general.type') }}</th>
                <th>{{ trans('documents.general.status') }}</th>
                <th>{{ trans('documents.general.assignee') }}</th>
                <th>{{ trans('general.created_at') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($assetDocuments as $document)
                <tr>
                    <td><a href="{{ route('documents.show', $document) }}">{{ $document->number }}</a></td>
                    <td>{{ trans('documents.types.'.$document->type) }}</td>
                    <td><x-document-status :status="$document->status" :expired="(bool) $document->replaced_by_id" /></td>
                    <td>{{ $document->assignedTo?->present()->fullName }}</td>
                    <td>{{ Helper::getFormattedDateObject($document->created_at, 'datetime', false) }}</td>
                </tr>
            @empty
                <tr><td colspan="5">{{ trans('documents.general.no_documents') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
