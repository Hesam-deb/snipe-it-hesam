@extends('layouts/default')

@section('title')
    {{ trans('macros.title') }}
    @parent
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <form method="POST" action="{{ route('macros.update') }}" autocomplete="off">
                @csrf
                @method('PUT')
                <div class="box box-default">
                    <div class="box-body">
                        <p class="help-block">{{ trans('macros.help') }}</p>
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                            </div>
                        @endif
                        <div class="table-responsive">
                            <table class="table table-condensed">
                                <thead>
                                    <tr>
                                        <th>{{ trans('macros.name') }}</th>
                                        <th>{{ trans('macros.checkin') }}</th>
                                        <th>{{ trans('macros.status') }}</th>
                                        <th>{{ trans('macros.maintenance') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {{-- One empty row to add with; save to get the next one. --}}
                                    @foreach (array_slice([...old('macros', $macros), ['name' => '']], 0, \App\Services\AssetMacros::MAX) as $i => $macro)
                                        <tr>
                                            <td><input class="form-control" type="text" dir="auto" maxlength="60" name="macros[{{ $i }}][name]" value="{{ $macro['name'] ?? '' }}" aria-label="{{ trans('macros.name') }}"></td>
                                            <td>
                                                <input type="hidden" name="macros[{{ $i }}][checkin]" value="0">
                                                <input type="checkbox" name="macros[{{ $i }}][checkin]" value="1" @checked($macro['checkin'] ?? false) aria-label="{{ trans('macros.checkin') }}">
                                            </td>
                                            @foreach (['status_id' => [$statuses, 'status'], 'maintenance_type_id' => [$types, 'maintenance']] as $key => [$options, $label])
                                                <td>
                                                    <select class="form-control" name="macros[{{ $i }}][{{ $key }}]" aria-label="{{ trans('macros.'.$label) }}">
                                                        <option value="">{{ trans('macros.none') }}</option>
                                                        @foreach ($options as $id => $name)
                                                            <option value="{{ $id }}" @selected((int) ($macro[$key] ?? 0) === $id)>{{ $name }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="box-footer">
                        <button type="submit" class="btn btn-success pull-right">{{ trans('general.save') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@stop
