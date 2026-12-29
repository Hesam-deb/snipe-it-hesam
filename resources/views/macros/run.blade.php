@extends('layouts/default')

@section('title')
    {{ $macro['name'] }}
    @parent
@stop

@section('content')
    <x-container class="col-lg-8 col-lg-offset-2 col-md-10 col-md-offset-1 col-sm-12 col-sm-offset-0">
        <form method="POST" action="{{ route('hardware.macro', $asset) }}" class="form-horizontal" autocomplete="off">
            @csrf
            <input type="hidden" name="macro" value="{{ $macro['name'] }}">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h2 class="box-title"><bdi>{{ $macro['name'] }}</bdi>: <bdi>{{ $asset->present()->fullName }}</bdi></h2>
                </div>
                <div class="box-body">
                    <p>{{ trans('macros.run_help') }}</p>
                    <ul>
                        @foreach ($steps as $step)<li>{{ $step }}</li>@endforeach
                    </ul>

                    <x-form.row :label="trans('documents.workshop.fault')" name="name" maxlength="100" :placeholder="trans('documents.workshop.sample.fault')" required />
                    @if ($macro['ask']['notes'] !== 'hidden')
                        <x-form.row :label="trans('macros.fault_notes')" name="notes" type="textarea" :required="$macro['ask']['notes'] === 'required'" />
                    @endif
                    @if ($macro['ask']['supplier_id'] !== 'hidden')
                        <x-input.supplier-select :label="trans('documents.workshop.sent_to')" name="supplier_id" :selected="old('supplier_id', $macro['supplier_id'])" :required="$macro['ask']['supplier_id'] === 'required'" />
                    @endif
                    @if ($macro['ask']['sent_at'] !== 'hidden')
                        <x-form.row
                            :label="trans('documents.workshop.sent_at')"
                            name="sent_at"
                            type="datetimepicker"
                            input_div_class="col-md-4"
                            :help_text="trans('documents.workshop.sent_at_help')"
                            :default_now="false"
                            :required="$macro['ask']['sent_at'] === 'required'"
                        />
                    @endif
                    @if ($macro['ask']['sent_via'] !== 'hidden')
                        <x-input.sent-via-select :selected="old('sent_via')" :required="$macro['ask']['sent_via'] === 'required'" />
                    @endif
                </div>
                <div class="box-footer">
                    <a class="btn btn-link" href="{{ route('hardware.show', $asset) }}">{{ trans('button.cancel') }}</a>
                    <button type="submit" class="btn btn-{{ $macro['color'] }} pull-right"><x-icon type="maintenances" class="fa-fw"/> {{ trans('macros.run') }}</button>
                </div>
            </div>
        </form>
    </x-container>
@stop
