@props(['status', 'expired' => false])
<span {{ $attributes->class(['label', match ($expired ? 'expired' : $status) {
    'signed' => 'label-success',
    'cancelled' => 'label-danger',
    'draft', 'expired' => 'label-default',
    default => 'label-warning',
}]) }}>{{ trans('documents.statuses.'.($expired ? 'expired' : $status)) }}</span>
