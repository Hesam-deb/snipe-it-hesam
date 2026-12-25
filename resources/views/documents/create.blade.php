@extends('layouts/default')

@section('title')
    {{ trans('documents.general.create') }}
    @parent
@stop

@section('content')
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            @if ($templates->isEmpty())
                <div class="alert alert-info">
                    <p>{{ trans('documents.general.template_setup_help') }}</p>
                    @can('view', \App\Models\DocumentTemplate::class)
                        <a href="{{ route('documents.templates.index') }}">{{ trans('documents.general.templates') }}</a>
                    @endcan
                </div>
            @else
                @php $source = old('asset_source', 'all'); @endphp
                <form method="POST" action="{{ route('documents.store') }}" accept-charset="UTF-8" class="form-horizontal">
                    @csrf
                    <div class="box box-default">
                        <div class="box-body">
                            <x-input.user-select
                                :label="trans('documents.general.assignee')"
                                name="assigned_to_id"
                                :selected="old('assigned_to_id', $user?->id)"
                                :required="true"
                                :hideNewButton="true"
                            />

                            <div class="form-group" role="radiogroup" aria-labelledby="asset-source-label">
                                <span class="col-md-3 control-label" id="asset-source-label"><strong>{{ trans('documents.general.assets') }}</strong></span>
                                <div class="col-md-7">
                                    <label class="form-control"><input type="radio" name="asset_source" value="all" @checked($source === 'all')> {{ trans('documents.general.all_assigned') }}</label>
                                    <label class="form-control"><input type="radio" name="asset_source" value="selected" @checked($source === 'selected')> {{ trans('documents.general.selected_assets') }}</label>
                                    <x-form.error name="asset_source" />
                                </div>
                            </div>

                            <div id="assigned-assets" class="form-group" hidden>
                                <div class="col-md-8 col-md-offset-3 table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th scope="col"><span class="sr-only">{{ trans('general.select') }}</span></th>
                                                <th scope="col">{{ trans('general.asset_tag') }}</th>
                                                <th scope="col">{{ trans('general.name') }}</th>
                                                <th scope="col">{{ trans('admin/hardware/form.model') }}</th>
                                                <th scope="col">{{ trans('admin/hardware/form.serial') }}</th>
                                                <th scope="col">{{ trans('documents.general.signature_state') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                    <p class="text-muted" hidden>{{ trans('documents.general.nothing_assigned') }}</p>
                                </div>
                            </div>
                            <div class="col-md-8 col-md-offset-3"><x-form.error name="assigned_asset_ids" /></div>

                            <div id="selected-assets" @if ($source === 'all') hidden @endif>
                                <x-input.asset-select
                                    :label="trans('documents.general.selected_assets')"
                                    name="asset_ids"
                                    :selected="old('asset_ids', [])"
                                    :multiple="true"
                                />
                            </div>

                            <x-form.row :label="trans('documents.general.template')" name="document_template_id" input_div_class="col-md-7 required">
                                <x-slot:input>
                                    <x-input.select
                                        name="document_template_id"
                                        id="document_template_id"
                                        style="width: 100%;"
                                        data-placeholder="{{ trans('documents.general.choose_template') }}"
                                        :selected="old('document_template_id', $templates->count() === 1 ? $templates->first()->id : null)"
                                        :includeEmpty="true"
                                        :options="$templates->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.trans('documents.types.'.$t->type).')'])->all()"
                                        required="required"
                                        aria-label="{{ trans('documents.general.template') }}"
                                    />
                                    <x-form.error name="document_template_id" />
                                </x-slot:input>
                            </x-form.row>

                            <x-form.row :label="trans('documents.general.notes')" name="notes">
                                <x-slot:input>
                                    <textarea class="form-control" name="notes" id="notes" rows="3">{{ old('notes') }}</textarea>
                                    <x-form.error name="notes" />
                                </x-slot:input>
                            </x-form.row>
                        </div>
                        <div class="box-footer text-right">
                            <a class="btn btn-link pull-left" href="{{ route('documents.index') }}">{{ trans('button.cancel') }}</a>
                            <button type="submit" class="btn btn-primary">{{ trans('documents.general.create') }}</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        $(function () {
            const ticked = @js(old('pick_assets') ? array_map('intval', old('assigned_asset_ids', [])) : ($assetId ? [$assetId] : null));
            const $box = $('#assigned-assets');
            const showAssigned = function () {
                const user = $('[name="assigned_to_id"]').val();
                const all = $('[name="asset_source"]:checked').val() === 'all';
                $('#selected-assets').prop('hidden', all);
                $box.prop('hidden', true).find('tbody').empty();
                if (!user || !all) {
                    return;
                }
                $.getJSON(@js(url('documents/assigned-assets')) + '/' + user).done(function (assets) {
                    // Over the limit of one document the list is cut, so the server decides and explains.
                    if (assets.length > 100 || user !== $('[name="assigned_to_id"]').val() || $('[name="asset_source"]:checked').val() !== 'all') {
                        return;
                    }
                    const rows = assets.map(function (asset) {
                        const $tick = $('<input>', { type: 'checkbox', name: 'assigned_asset_ids[]', value: asset.id, 'aria-label': asset.asset_tag }).prop('checked', !ticked || ticked.includes(asset.id));
                        return $('<tr>').append($('<td>').append($tick), [asset.asset_tag, asset.name, asset.model, asset.serial].map(function (value) {
                            return $('<td>', { dir: 'auto' }).text(value || '');
                        }), $('<td>').append(asset.signed_on
                            ? $('<span>', { class: 'text-muted' }).text(@js(trans('documents.general.signed_on')).replace(':number', asset.signed_on))
                            : $('<span>', { class: 'label label-primary' }).text(@js(trans('documents.general.new_item')))));
                    });
                    if (rows.length) {
                        rows[0].find('td:first').prepend($('<input>', { type: 'hidden', name: 'pick_assets', value: 1 }));
                    }
                    $box.find('tbody').append(rows);
                    $box.find('table').prop('hidden', !rows.length);
                    $box.find('p').prop('hidden', rows.length > 0);
                    $box.prop('hidden', false);
                });
            };
            $('[name="asset_source"], [name="assigned_to_id"]').on('change', showAssigned);
            showAssigned();
        });
    </script>
@stop
