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
                                :selected="old('assigned_to_id')"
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
            $('[name="asset_source"]').on('change', function () {
                $('#selected-assets').prop('hidden', this.value === 'all');
            });
        });
    </script>
@stop
