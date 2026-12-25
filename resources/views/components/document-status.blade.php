@props(['status'])
<span {{ $attributes->class(['label', match ($status) {
    'signed' => 'label-success',
    'cancelled' => 'label-danger',
    'draft' => 'label-default',
    default => 'label-warning',
}]) }}>{{ trans('documents.statuses.'.$status) }}</span>
