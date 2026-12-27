@extends('layouts/default')

@section('title')
    {{ $item->exists ? $item->name : trans('documents.general.create_template') }}
    @parent
@stop

@push('css')
    <style>
        .document-template-form select, .document-template-form select option { background-color: var(--box-bg, #fff) !important; color: var(--color-fg, #373636) !important; color-scheme: inherit; }
        .document-template-form .document-checkbox.document-checkbox { display: flex; align-items: center; gap: 8px; padding: 0; margin: 0; font-weight: normal; }
        .document-template-form .document-checkbox input[type="checkbox"] { position: static; margin: 0; flex: none; }
        .document-template-form summary { display: list-item; cursor: pointer; }
        .document-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); column-gap: 16px; align-items: start; }
        #form-fields input[type="text"], #form-fields select { min-width: 130px; }
        .document-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px; }
        .document-toolbar label { margin: 0; }
        .document-toolbar select.form-control { width: auto; max-width: 240px; }
        .document-template-form .nav-tabs-custom { margin-bottom: 0; }
        .document-template-form .tab-pane h4:not(:first-child) { margin-top: 20px; }
        .document-template-form .tab-content { clear: both; }
        @media (min-width: 1200px) {
            /* The layout hides overflow, which would stop the preview from following the page. */
            .wrapper { overflow: clip !important; }
            .document-editor { display: flex; }
            .document-preview { position: sticky; top: 10px; }
        }
    </style>
@endpush

@section('header_right')
    @if ($item->exists)
        <a href="{{ route('documents.templates.show', $item) }}" class="btn btn-default">{{ trans('documents.general.versions') }}</a>
        <a href="{{ route('documents.templates.preview', $item) }}" class="btn btn-default" target="_blank" rel="noopener"><i class="fa fa-print" aria-hidden="true"></i> {{ trans('documents.general.preview') }}</a>
    @endif
@stop

@section('content')
    @php
        $service = app(\App\Services\Documents\TemplateService::class);
        $terms = $service->terms($item);
        $language = strtolower(old('language', $item->language) ?: 'en');
        $languages = ['en' => 'English', 'fa' => 'فارسی'];
        $language = isset($languages[substr($language, 0, 2)]) ? substr($language, 0, 2) : $language;
        $tabs = ['agreement', 'header', 'content', 'signatures', 'page'];
    @endphp
    <div class="row document-editor">
        <div class="col-lg-6">
            <form id="document-template" method="POST" class="document-template-form" enctype="multipart/form-data" accept-charset="UTF-8"
                  action="{{ $item->exists ? route('documents.templates.update', $item) : route('documents.templates.store') }}">
                @csrf
                <input type="hidden" name="layout_submitted" value="1">
                <input type="hidden" name="publish" id="publish" value="0">

                <div class="box box-default">
                    <div class="box-body">
                        @if ($item->exists)
                            <p><x-document-template-status :$item :$changed /></p>
                        @endif
                        <div class="document-grid">
                            <div class="form-group">
                                <label for="name">{{ trans('general.name') }}</label>
                                <input id="name" name="name" class="form-control" maxlength="191" required value="{{ old('name', $item->name) }}" data-preview-default="{{ trans('documents.general.template') }}">
                                <x-form.error name="name" />
                            </div>
                            <div class="form-group">
                                <label for="type">{{ trans('documents.general.type') }}</label>
                                <select id="type" name="type" class="form-control" required>
                                    @foreach (\App\Models\DocumentTemplate::TYPES as $type)
                                        <option value="{{ $type }}" @selected(old('type', $item->type) === $type)>{{ trans('documents.types.'.$type) }}</option>
                                    @endforeach
                                </select>
                                <x-form.error name="type" />
                            </div>
                            <div class="form-group">
                                <label for="language">{{ trans('general.language') }}</label>
                                <select id="language" name="language" class="form-control">
                                    @foreach ($languages + [$language => $language] as $code => $name)
                                        <option value="{{ $code }}" @selected($language === $code)>{{ $name }}</option>
                                    @endforeach
                                </select>
                                <x-form.error name="language" />
                            </div>
                        </div>
                        <input type="hidden" name="active" value="0">
                        <label class="document-checkbox"><input id="active" type="checkbox" name="active" value="1" @checked(old('active', $item->exists ? $item->active : true))> {{ trans('documents.general.active_help') }}</label>
                    </div>
                </div>

                <div class="nav-tabs-custom">
                    <ul class="nav nav-tabs" role="tablist">
                        @foreach ($tabs as $tab)
                            <li role="presentation" @class(['active' => $loop->first])><a href="#tab-{{ $tab }}" id="tab-{{ $tab }}-link" role="tab" data-toggle="tab" aria-controls="tab-{{ $tab }}">{{ trans('documents.tabs.'.$tab) }}</a></li>
                        @endforeach
                    </ul>
                    <div class="tab-content">
                        <div class="document-toolbar" id="placeholder-bar">
                            <label for="placeholder">{{ trans('documents.custom.insert_field') }}</label>
                            <select id="placeholder" class="form-control input-sm">
                                @foreach (\App\Services\Documents\PlaceholderRegistry::available() as $key => $description)
                                    @if ($key !== 'company.logo')
                                        <option value="{{ $key }}">{{ $description }}</option>
                                    @endif
                                @endforeach
                                <option value="@loop">{{ trans('documents.general.asset_loop') }}</option>
                            </select>
                            <button id="insert-placeholder" type="button" class="btn btn-default btn-sm">{{ trans('documents.custom.insert') }}</button>
                            <span id="placeholder-target" class="text-muted small" aria-live="polite"></span>
                        </div>

                        <div class="tab-pane active" id="tab-agreement" role="tabpanel" aria-labelledby="tab-agreement-link">
                            <div class="form-group">
                                <input type="hidden" name="eula_enabled" value="0">
                                <label class="document-checkbox"><input id="eula_enabled" type="checkbox" name="eula_enabled" value="1" @checked(old('eula_enabled', $item->exists ? $terms['eula_enabled'] : true))> {{ trans('documents.general.include_terms') }}</label>
                            </div>
                            <div id="eula-fields">
                                <div class="document-grid">
                                    <div class="form-group">
                                        <label for="eula_title">{{ trans('documents.general.eula_title') }}</label>
                                        <input id="eula_title" name="eula_title" class="form-control placeholder-target" maxlength="191" value="{{ old('eula_title', $item->exists ? $terms['eula_title'] : trans('documents.general.terms_title_placeholder')) }}" data-preview-default="{{ trans('documents.general.terms_title_placeholder') }}">
                                        <x-form.error name="eula_title" />
                                    </div>
                                    <div class="form-group">
                                        <label for="eula_version">{{ trans('documents.general.eula_version') }}</label>
                                        <input id="eula_version" name="eula_version" class="form-control" maxlength="40" value="{{ old('eula_version', $item->exists ? $terms['eula_version'] : '1.0') }}" data-preview-default="1.0">
                                        <x-form.error name="eula_version" />
                                    </div>
                                    <div class="form-group">
                                        <label for="eula_format">{{ trans('documents.general.format') }}</label>
                                        <select id="eula_format" name="eula_format" class="form-control">
                                            <option value="markdown" @selected(old('eula_format', $terms['eula_format']) === 'markdown')>{{ trans('documents.general.markdown') }}</option>
                                            <option value="plain" @selected(old('eula_format', $terms['eula_format']) === 'plain')>{{ trans('documents.general.plain_text') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <label for="eula_body">{{ trans('documents.general.eula_body') }}</label>
                                <div class="document-toolbar" id="markdown-toolbar" role="group" aria-label="{{ trans('documents.general.markdown') }}">
                                    @foreach (['heading', 'bold', 'italic', 'bullets', 'numbers', 'quote', 'table'] as $format)
                                        <button type="button" class="btn btn-sm btn-default" data-markdown="{{ $format }}">{{ trans('documents.general.markdown_'.$format) }}</button>
                                    @endforeach
                                </div>
                                <textarea dir="auto" class="form-control placeholder-target" name="eula_body" id="eula_body" rows="18" maxlength="60000" placeholder="{{ trans('documents.general.terms_placeholder') }}" data-preview-default="{{ trans('documents.general.terms_placeholder') }}">{{ old('eula_body', $terms['eula_body']) }}</textarea>
                                <x-form.error name="eula_body" />
                                <details style="margin-top: 10px;">
                                    <summary>{{ trans('documents.general.terms_topics') }}</summary>
                                    <ul style="margin-top: 8px;">
                                        @foreach (['care', 'security', 'incidents', 'return'] as $topic)
                                            <li>{{ trans('documents.general.terms_'.$topic) }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            </div>
                        </div>

                        <div class="tab-pane" id="tab-header" role="tabpanel" aria-labelledby="tab-header-link">
                            <h4>{{ trans('documents.custom.header') }}</h4>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="title" type="text" max="191" />
                                <x-document-setting :item="$item" section="header_config" field="date_calendar" type="select" default="both" :options="['gregorian' => trans('documents.custom.gregorian'), 'jalali' => trans('documents.custom.jalali'), 'both' => trans('documents.custom.both')]" />
                                <x-document-setting :item="$item" section="header_config" field="date_format" type="select" default="Y-m-d" :options="['Y-m-d' => 'YYYY-MM-DD', 'Y/m/d' => 'YYYY/MM/DD', 'd/m/Y' => 'DD/MM/YYYY', 'm/d/Y' => 'MM/DD/YYYY', 'd.m.Y' => 'DD.MM.YYYY']" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="show_header" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_logo" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_company" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_number" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_date" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_rule" type="checkbox" :default="true" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="logo_height" type="number" :default="56" min="15" max="150" />
                            </div>
                            <p class="help-block">{{ trans('documents.custom.logo_help') }}</p>
                            <div class="document-grid">
                                <x-document-image name="logo_image" :current="$item->header_config['logo_image'] ?? null" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="left_text" type="textarea"  />
                                <x-document-setting :item="$item" section="header_config" field="right_text" type="textarea"  />
                            </div>
                            <h4>{{ trans('documents.custom.footer') }}</h4>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="footer_config" field="show_footer" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="footer_config" field="show_pages" type="checkbox" :default="true" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="footer_config" field="text" type="textarea" max="2000" />
                                <x-document-setting :item="$item" section="footer_config" field="font_size" type="number" :default="7" min="6" max="20" step="0.5" />
                                <x-document-setting :item="$item" section="footer_config" field="alignment" type="select" default="left" :options="['left' => trans('documents.custom.left'), 'center' => trans('documents.custom.center'), 'right' => trans('documents.custom.right')]" />
                            </div>
                        </div>

                        <div class="tab-pane" id="tab-content" role="tabpanel" aria-labelledby="tab-content-link">
                            <h4>{{ trans('documents.custom.sections') }}</h4>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="show_title" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_assignee" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_assets" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_notes" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_provenance" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="header_config" field="show_revision" type="checkbox" :default="true" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="asset_alignment" type="select" default="start" :options="['start' => trans('documents.custom.start'), 'center' => trans('documents.custom.center'), 'ltr' => trans('documents.custom.ltr'), 'rtl' => trans('documents.custom.rtl')]" />
                                <x-document-setting :item="$item" section="header_config" field="terms_position" type="select" default="after_assets" :options="['before_assets' => trans('documents.custom.before_assets'), 'after_assets' => trans('documents.custom.after_assets')]" />
                            </div>
                            <h4>{{ trans('documents.custom.fields') }}</h4>
                            <p class="help-block">{{ trans('documents.custom.fields_help') }}</p>
                            <div class="table-responsive">
                                <table class="table table-condensed" id="form-fields">
                                    <thead>
                                        <tr>
                                            <th><span class="sr-only">{{ trans('documents.workshop.design.move_up') }}</span></th>
                                            <th>{{ trans('documents.workshop.design.label') }}</th>
                                            <th>{{ trans('documents.custom.field_source') }}</th>
                                            <th>{{ trans('documents.workshop.design.width') }}</th>
                                            <th>{{ trans('documents.workshop.design.large') }}</th>
                                            <th>{{ trans('documents.workshop.design.tall') }}</th>
                                            <th><span class="sr-only">{{ trans('documents.workshop.design.remove') }}</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (old('header_config.fields', session()->hasOldInput() ? [] : ($item->header_config['fields'] ?? [])) as $field)
                                            @include('documents.templates.field')
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @foreach ($errors->get('header_config.fields*') as $messages)
                                <span class="alert-msg" role="alert">{{ implode(' ', (array) $messages) }}</span>
                            @endforeach
                            <template id="form-field">@include('documents.templates.field', ['field' => ['key' => 'custom_0']])</template>
                            <button type="button" id="add-field" class="btn btn-sm btn-default" style="margin-bottom: 15px;">{{ trans('documents.custom.field_add') }}</button>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="fields_position" type="select" default="top" :options="['top' => trans('documents.custom.fields_top'), 'bottom' => trans('documents.custom.fields_bottom')]" />
                                <x-document-setting :item="$item" section="header_config" field="color" type="color" default="#000000" />
                            </div>
                            <h4>{{ trans('documents.general.asset_columns') }}</h4>
                            @php $columns = old('asset_columns', $item->asset_columns ?? $service->defaultAssetColumns()); @endphp
                            <div class="document-grid">
                                @foreach (array_unique([...$columns, ...\App\Services\Documents\TemplateService::ASSET_COLUMNS]) as $column)
                                    <div class="form-group"><label class="document-checkbox"><input type="checkbox" name="asset_columns[]" value="{{ $column }}" @checked(in_array($column, $columns))> {{ trans('documents.columns.'.$column) }}</label></div>
                                @endforeach
                            </div>
                            <x-form.error name="asset_columns" />
                            <div class="form-group">
                                <label for="body">{{ trans('documents.general.body') }}</label>
                                <textarea dir="auto" class="form-control placeholder-target" name="body" id="body" rows="4">{{ old('body', $item->body) }}</textarea>
                                <p class="help-block">{{ trans('documents.general.introduction_help') }}</p>
                                <x-form.error name="body" />
                            </div>
                        </div>

                        <div class="tab-pane" id="tab-signatures" role="tabpanel" aria-labelledby="tab-signatures-link">
                            <h4>{{ trans('documents.custom.signers') }}</h4>
                            @php $roles = (array) old('signature_roles', $item->signature_config['roles'] ?? ['employee', 'it_representative']); @endphp
                            <p class="help-block">{{ trans('documents.custom.signature_help') }}</p>
                            <x-form.error name="signature_roles" />
                            @foreach (['employee', 'it_representative', 'manager', 'custom'] as $role)
                                <div class="row form-group">
                                    <div class="col-sm-5"><label class="document-checkbox"><input type="checkbox" name="signature_roles[]" value="{{ $role }}" @checked(in_array($role, $roles))> {{ trans('documents.custom.role_'.$role) }}</label></div>
                                    <div class="col-sm-7">
                                        <input class="form-control" id="signature-label-{{ $role }}" name="signature_config[labels][{{ $role }}]" maxlength="100" required aria-label="{{ trans('documents.custom.printed_label') }}: {{ trans('documents.custom.role_'.$role) }}" value="{{ old('signature_config.labels.'.$role, $item->signature_config['labels'][$role] ?? trans('documents.custom.role_'.$role)) }}">
                                        <x-form.error :name="'signature_config.labels.'.$role" />
                                    </div>
                                </div>
                            @endforeach
                            <h4>{{ trans('documents.custom.signature_design') }}</h4>
                            <x-document-setting :item="$item" section="signature_config" field="heading" type="text"  />
                            <x-document-setting :item="$item" section="signature_config" field="instructions" type="textarea" max="2000" />
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="signature_config" field="columns" type="select" :default="2" :options="[1 => '1', 2 => '2', 3 => '3', 4 => '4']" />
                                <x-document-setting :item="$item" section="signature_config" field="space" type="number" :default="12" min="5" max="40" step="1" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="signature_config" field="show_name" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="signature_config" field="show_date" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="signature_config" field="show_line" type="checkbox" :default="true" />
                                <x-document-setting :item="$item" section="signature_config" field="show_stamp" type="checkbox" :default="false" />
                                <x-document-image name="stamp_image" :current="$item->signature_config['stamp'] ?? null" />
                            </div>
                        </div>

                        <div class="tab-pane" id="tab-page" role="tabpanel" aria-labelledby="tab-page-link">
                            <h4>{{ trans('documents.custom.page') }}</h4>
                            <div class="document-grid">
                                <div class="form-group">
                                    <label for="page_size">{{ trans('documents.general.page_size') }}</label>
                                    <select id="page_size" name="page_size" class="form-control">
                                        @foreach (['A4' => 'A4', 'LETTER' => 'Letter', 'LEGAL' => 'Legal'] as $size => $label)
                                            <option value="{{ $size }}" @selected(old('page_size', $item->page_size) === $size)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <x-form.error name="page_size" />
                                </div>
                                <div class="form-group">
                                    <label for="orientation">{{ trans('documents.general.orientation') }}</label>
                                    <select id="orientation" name="orientation" class="form-control">
                                        @foreach (['P' => 'portrait', 'L' => 'landscape'] as $orientation => $label)
                                            <option value="{{ $orientation }}" @selected(old('orientation', $item->orientation) === $orientation)>{{ trans('documents.general.'.$label) }}</option>
                                        @endforeach
                                    </select>
                                    <x-form.error name="orientation" />
                                </div>
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="margin_top" type="number" :default="34" min="10" max="60" step="1" />
                                <x-document-setting :item="$item" section="header_config" field="margin_bottom" type="number" :default="20" min="10" max="60" step="1" />
                                <x-document-setting :item="$item" section="header_config" field="margin_left" type="number" :default="15" min="10" max="60" step="1" />
                                <x-document-setting :item="$item" section="header_config" field="margin_right" type="number" :default="15" min="10" max="60" step="1" />
                            </div>
                            <p class="help-block">{{ trans('documents.custom.margin_help') }}</p>
                            <h4>{{ trans('documents.custom.text_style') }}</h4>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="font_family" type="select" default="dejavusans" :options="\App\Services\Documents\DocumentFonts::FAMILIES" />
                                <x-document-setting :item="$item" section="header_config" field="alignment" type="select" default="start" :options="['start' => trans('documents.custom.start'), 'left' => trans('documents.custom.left'), 'right' => trans('documents.custom.right'), 'center' => trans('documents.custom.center'), 'justify' => trans('documents.custom.justify')]" />
                            </div>
                            <div class="form-group" id="custom-font-field">
                                <label for="custom_font">{{ trans('documents.custom.custom_font') }}</label>
                                <input type="file" id="custom_font" name="custom_font" accept=".ttf,font/ttf">
                                @if ($item->header_config['custom_font']['name'] ?? null)
                                    <p>{{ trans('documents.workshop.design.font_current') }}: <bdi>{{ $item->header_config['custom_font']['name'] }}</bdi></p>
                                @endif
                                <p class="help-block">{{ trans('documents.custom.font_help') }}</p>
                                <x-form.error name="custom_font" />
                            </div>
                            <div class="document-grid">
                                <x-document-setting :item="$item" section="header_config" field="font_size" type="number" :default="9" min="6" max="30" step="0.5" />
                                <x-document-setting :item="$item" section="header_config" field="heading_size" type="number" :default="14" min="6" max="30" step="0.5" />
                                <x-document-setting :item="$item" section="header_config" field="header_size" type="number" :default="9" min="6" max="30" step="0.5" />
                                <x-document-setting :item="$item" section="header_config" field="line_height" type="number" :default="1.25" min="1" max="2" step="0.05" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box box-default">
                    <div class="box-body">
                        <p class="text-muted">{{ trans('documents.general.publish_help') }}</p>
                        <button type="submit" class="btn btn-default" data-publish="0">{{ trans('documents.general.save_draft') }}</button>
                        @can('update', \App\Models\DocumentTemplate::class)
                            <button type="submit" class="btn btn-primary" data-publish="1">{{ trans('documents.general.save_publish') }}</button>
                        @endcan
                        <a class="btn btn-link pull-right" href="{{ route('documents.templates.index') }}">{{ trans('button.cancel') }}</a>
                    </div>
                </div>
            </form>
        </div>

        <div class="col-lg-6">
            <x-document-preview :url="route('documents.templates.draft-preview', $item->exists ? $item : null)" form="document-template" />
        </div>
    </div>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        $(function () {
            var form = document.getElementById('document-template');
            var terms = document.getElementById('eula_body');
            var target = terms;

            function setTarget(input) {
                target = input;
                $('#placeholder-bar').toggle(!!input);
                if (input) {
                    $('#placeholder-target').text(@json(trans('documents.custom.inserting_into')) + ' ' + $('label[for="' + input.id + '"]').first().text().trim());
                }
            }
            function insert(input, value) {
                input.setRangeText(value, input.selectionStart, input.selectionEnd, 'end');
                input.focus();
                input.dispatchEvent(new Event('input', {bubbles: true}));
            }
            function openTab(element) {
                $('a[href="#' + $(element).closest('.tab-pane').attr('id') + '"]').tab('show');
            }

            $('.placeholder-target').on('focus', function () { setTarget(this); });
            $(form).find('[data-toggle="tab"]').on('shown.bs.tab', function () {
                setTarget($(this.getAttribute('href')).find('.placeholder-target')[0]);
                try { sessionStorage.setItem('document-template-tab', this.id); } catch (error) { /* The tab is only remembered when storage is allowed. */ }
            });
            $('#insert-placeholder').on('click', function () {
                var key = $('#placeholder').val();
                var value = '{' + '{' + key + '}' + '}';
                if (key === '@loop') {
                    value = '@{{#assets}}\n@{{asset.asset_tag}} — @{{asset.name}} (@{{asset.serial}})\n@{{/assets}}';
                } else if (key.indexOf('@loop.') === 0) {
                    value = '@{{#assets}}\n{' + '{' + key.substring(6) + '}' + '}\n@{{/assets}}';
                }
                insert(target, value);
            });

            $('[data-markdown]').on('click', function () {
                var start = terms.selectionStart;
                var action = $(this).data('markdown');
                var text = terms.value.substring(start, terms.selectionEnd) || $(this).text().trim();
                var value;
                if (action === 'bold' || action === 'italic') {
                    var marker = action === 'bold' ? '**' : '*';
                    value = marker + text + marker;
                } else if (action === 'table') {
                    value = '\n| ' + @json(trans('general.name')) + ' | ' + @json(trans('documents.general.details')) + ' |\n| --- | --- |\n|  |  |\n';
                } else {
                    var prefixes = {heading: '## ', bullets: '- ', quote: '> '};
                    value = (start > 0 && terms.value[start - 1] !== '\n' ? '\n' : '') + text.split('\n').map(function (line, index) {
                        return (action === 'numbers' ? (index + 1) + '. ' : prefixes[action]) + line;
                    }).join('\n') + '\n';
                }
                insert(terms, value);
            });

            function updateTerms() {
                var enabled = $('#eula_enabled').is(':checked');
                $('#eula-fields').toggle(enabled);
                $('#eula_title, #eula_version, #eula_body').prop('required', enabled);
                $('#markdown-toolbar').toggle($('#eula_format').val() === 'markdown');
            }
            function updateFont() {
                $('#custom-font-field').toggle($('#header_config_font_family').val() === 'custom');
            }
            var rows = document.querySelector('#form-fields tbody');
            function fieldsChanged() {
                $('#form-fields').toggle(rows.rows.length > 0);
                form.dispatchEvent(new Event('input', {bubbles: true}));
            }
            $(rows).on('click', 'button', function () {
                var row = this.closest('tr');
                if (this.dataset.move === 'up' && row.previousElementSibling) {
                    row.previousElementSibling.before(row);
                } else if (this.dataset.move === 'down' && row.nextElementSibling) {
                    row.nextElementSibling.after(row);
                } else if ('remove' in this.dataset) {
                    row.remove();
                }
                this.focus();
                fieldsChanged();
            });
            $('#add-field').on('click', function () {
                var number = 1;
                while (rows.querySelector('[data-key="custom_' + number + '"]')) { number++; }
                rows.insertAdjacentHTML('beforeend', document.getElementById('form-field').innerHTML.replaceAll('custom_0', 'custom_' + number));
                fieldsChanged();
                rows.lastElementChild.querySelector('input[type="text"]').focus();
            });
            $('#form-fields').toggle(rows.rows.length > 0);

            $('#eula_enabled, #eula_format').on('change', updateTerms);
            $('#header_config_font_family').on('change', updateFont);
            updateTerms();
            updateFont();
            setTarget(terms);

            // Snipe-IT disables the buttons on submit, so a value on the button itself would not be sent.
            $('[data-publish]').on('click', function () { $('#publish').val($(this).data('publish')); });

            // The browser cannot point at a required field in a closed tab.
            var opened = false;
            form.addEventListener('invalid', function (event) {
                if (!opened) {
                    opened = true;
                    openTab(event.target);
                    setTimeout(function () { opened = false; event.target.reportValidity(); }, 200);
                }
            }, true);

            var problem = $(form).find('.tab-pane .alert-msg')[0];
            if (problem) {
                openTab(problem);
            } else {
                try { $(document.getElementById(sessionStorage.getItem('document-template-tab'))).tab('show'); } catch (error) { /* See above. */ }
            }
        });
    </script>
@stop
