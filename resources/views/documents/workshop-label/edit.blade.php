@extends('layouts/default')

@section('title')
    {{ trans('documents.workshop.design.heading') }}
    @parent
@stop

@push('css')
    <style>
        .label-design select, .label-design select option { background-color: var(--box-bg, #fff) !important; color: var(--color-fg, #373636) !important; }
        .label-design td { vertical-align: middle !important; }
        .label-design td input[type="text"] { min-width: 130px; }
        .label-design td select { min-width: 120px; }
        .label-preview { direction: ltr; overflow: hidden; background: #e9ecef; }
        .label-preview iframe { border: 0; transform-origin: 0 0; display: block; }
    </style>
@endpush

@section('content')
    <div class="row label-design">
        <div class="col-lg-7">
            <form id="label-design" method="POST" action="{{ route('documents.workshop-label.update') }}" enctype="multipart/form-data" autocomplete="off">
                @csrf
                @method('PUT')
                <div class="box box-default">
                    <div class="box-body">
                        <p class="help-block">{{ trans('documents.workshop.design.help') }}</p>
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                            </div>
                        @endif
                        <div class="row">
                            <div class="form-group col-sm-6">
                                <label for="design-title">{{ trans('documents.workshop.design.title') }}</label>
                                <input id="design-title" class="form-control" type="text" dir="auto" name="title" maxlength="60" value="{{ $design['title'] ?? trans('documents.workshop.title', [], $design['language']) }}" data-standard="{{ json_encode(\App\Services\Documents\WorkshopLabelDesign::standardNames('title')) }}" placeholder="{{ trans('documents.workshop.title', [], $design['language']) }}">
                            </div>
                            <div class="form-group col-sm-3">
                                <label for="design-language">{{ trans('documents.workshop.design.language') }}</label>
                                <select id="design-language" class="form-control" name="language">
                                    @foreach (\App\Services\Documents\WorkshopLabelDesign::LANGUAGES as $language)
                                        <option value="{{ $language }}" @selected($design['language'] === $language)>{{ trans('documents.workshop.design.'.$language) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-sm-3">
                                <label for="design-size">{{ trans('documents.workshop.design.default_size') }}</label>
                                <select id="design-size" class="form-control" name="default_size">
                                    @foreach (array_keys(\App\Services\Documents\WorkshopLabelDesign::SIZES) as $size)
                                        <option value="{{ $size }}" @selected($design['default_size'] === $size)>{{ trans('documents.workshop.'.$size) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-sm-3">
                                <label for="design-scale">{{ trans('documents.workshop.design.text_scale') }}</label>
                                <input id="design-scale" class="form-control" type="number" name="text_scale" min="80" max="130" step="5" required value="{{ $design['text_scale'] }}">
                            </div>
                            <div class="form-group col-sm-3">
                                <label for="design-color">{{ trans('documents.workshop.design.color') }}</label>
                                <input id="design-color" class="form-control" type="color" name="color" value="{{ $design['color'] }}">
                            </div>
                            <div class="form-group col-sm-3">
                                <label for="design-date">{{ trans('documents.workshop.design.date_type') }}</label>
                                <select id="design-date" class="form-control" name="date_type">
                                    @foreach (\App\Services\Documents\WorkshopLabelDesign::DATE_TYPES as $type)
                                        <option value="{{ $type }}" @selected($design['date_type'] === $type)>{{ trans('documents.workshop.design.'.$type) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-sm-3">
                                <input type="hidden" name="show_logo" value="0">
                                <label class="form-control" style="margin-top: 25px">
                                    <input type="checkbox" name="show_logo" value="1" @checked($design['show_logo'])>
                                    {{ trans('documents.workshop.design.show_logo') }}
                                </label>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-sm-6">
                                <label for="design-font">{{ trans('documents.workshop.design.font') }}</label>
                                <select id="design-font" class="form-control" name="font_family">
                                    @foreach (array_keys(\App\Services\Documents\WorkshopLabelDesign::FONTS) as $font)
                                        <option value="{{ $font }}" @selected($design['font_family'] === $font)>{{ trans('documents.workshop.design.font_'.$font) }}</option>
                                    @endforeach
                                </select>
                                <p class="help-block">{{ trans('documents.workshop.design.font_help') }}</p>
                            </div>
                            <div class="form-group col-sm-6">
                                <label for="design-layout">{{ trans('documents.workshop.design.layout') }}</label>
                                <select id="design-layout" class="form-control" name="layout">
                                    @foreach (\App\Services\Documents\WorkshopLabelDesign::LAYOUTS as $layout)
                                        <option value="{{ $layout }}" @selected($design['layout'] === $layout)>{{ trans('documents.workshop.design.layout_'.$layout) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-sm-6" id="design-font-upload" @if ($design['font_family'] !== 'custom') hidden @endif>
                                <label for="design-font-file">{{ trans('documents.workshop.design.font_file') }}</label>
                                <input id="design-font-file" type="file" name="custom_font" accept=".ttf,font/ttf">
                                <p class="help-block">
                                    @if ($design['custom_font'])
                                        {{ trans('documents.workshop.design.font_current') }}: <bdi>{{ $design['custom_font']['name'] }}</bdi>.
                                    @endif
                                    {{ trans('documents.workshop.design.font_file_help') }}
                                </p>
                            </div>
                        </div>

                        <h4>{{ trans('documents.workshop.design.fields') }}</h4>
                        <p class="help-block">{{ trans('documents.workshop.design.fields_help') }}</p>
                        <div class="table-responsive">
                            <table class="table table-condensed">
                                <thead>
                                    <tr>
                                        <th><span class="sr-only">{{ trans('documents.workshop.design.move_up') }}</span></th>
                                        <th>{{ trans('documents.workshop.design.show') }}</th>
                                        <th>{{ trans('documents.workshop.design.label') }}</th>
                                        <th>{{ trans('documents.workshop.design.width') }}</th>
                                        <th>{{ trans('documents.workshop.design.large') }}</th>
                                        <th>{{ trans('documents.workshop.design.tall') }}</th>
                                        <th><span class="sr-only">{{ trans('documents.workshop.design.remove') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody id="design-fields">
                                    @foreach ($design['fields'] as $field)
                                        @include('documents.workshop-label.field')
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <template id="design-extra">
                            @include('documents.workshop-label.field', ['field' => ['key' => 'custom_0', 'label' => null, 'width' => 'third', 'visible' => true, 'large' => false, 'tall' => false]])
                        </template>
                        <button type="button" id="design-add" class="btn btn-sm btn-default">{{ trans('documents.workshop.design.add') }}</button>
                    </div>
                    <div class="box-footer">
                        <button type="submit" class="btn btn-success pull-right">{{ trans('general.save') }}</button>
                        <button type="submit" form="design-reset" class="btn btn-default">{{ trans('documents.workshop.design.reset') }}</button>
                    </div>
                </div>
            </form>
            <form id="design-reset" method="POST" action="{{ route('documents.workshop-label.destroy') }}">
                @csrf
                @method('DELETE')
            </form>
        </div>

        <div class="col-lg-5">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">{{ trans('documents.workshop.design.preview') }}</h3>
                </div>
                <div class="box-body">
                    <div class="btn-group" role="group" aria-label="{{ trans('documents.workshop.size') }}" style="margin-bottom: 10px">
                        @foreach (\App\Services\Documents\WorkshopLabelDesign::SIZES as $size => $paper)
                            <button type="button" class="btn btn-sm btn-default" data-preview-size="{{ $size }}" data-width="{{ $paper[0] }}" data-height="{{ $paper[1] }}" data-label-height="{{ \App\Services\Documents\WorkshopLabelDesign::SIZES[\App\Services\Documents\WorkshopLabelDesign::CUT_SHEETS[$size] ?? $size][1] }}" aria-pressed="false">{{ trans('documents.workshop.'.$size) }}</button>
                        @endforeach
                    </div>
                    <div id="preview-message" class="alert alert-warning" role="status" hidden></div>
                    <div class="label-preview">
                        {{-- No scripts run in here. allow-same-origin only lets this page measure the label. --}}
                        <iframe id="label-preview" sandbox="allow-same-origin" title="{{ trans('documents.workshop.design.preview') }}"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        (function () {
            const form = document.getElementById('label-design');
            const rows = document.getElementById('design-fields');
            const frame = document.getElementById('label-preview');
            const message = document.getElementById('preview-message');
            const sizes = document.querySelectorAll('[data-preview-size]');
            const pixelsPerMm = 96 / 25.4;
            let size = document.querySelector('[data-preview-size="{{ $design['default_size'] }}"]');
            let pending;
            let timer;

            function show(text) {
                message.textContent = text;
                message.hidden = text === '';
            }

            function fit() {
                const width = size.dataset.width * pixelsPerMm;
                const scale = Math.min(1, frame.parentElement.clientWidth / width);
                const height = frame.contentDocument.documentElement ? Math.max(size.dataset.height * pixelsPerMm, frame.contentDocument.body.scrollHeight) : 0;
                frame.style.width = width + 'px';
                frame.style.height = height + 'px';
                frame.style.transform = 'scale(' + scale + ')';
                frame.parentElement.style.height = height * scale + 'px';
            }

            async function preview() {
                if (pending) {
                    pending.abort();
                }
                const request = pending = new AbortController();
                const data = new FormData(form);
                data.delete('_method');
                data.append('size', size.dataset.previewSize);
                sizes.forEach(function (button) {
                    button.classList.toggle('active', button === size);
                    button.setAttribute('aria-pressed', button === size);
                });
                try {
                    const response = await fetch('{{ route('documents.workshop-label.preview') }}', {
                        method: 'POST', body: data, signal: request.signal, headers: {Accept: 'application/json'},
                    });
                    // Snipe-IT reports validation errors as JSON with status 200.
                    if (response.ok && response.headers.get('Content-Type').includes('json')) {
                        const problems = (await response.json()).messages;
                        show([...new Set(Object.values(problems).flat())].join(' '));
                        return;
                    }
                    if (!response.ok) {
                        throw new Error(response.status);
                    }
                    const html = await response.text();
                    if (request === pending) {
                        frame.srcdoc = html;
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        show(@json(trans('documents.workshop.design.preview_failed')));
                    }
                }
            }

            function changed() {
                clearTimeout(timer);
                timer = setTimeout(preview, 300);
            }

            frame.addEventListener('load', async function () {
                const page = frame.contentDocument;
                const label = page.querySelector('.label');
                if (!label) {
                    return;
                }
                await page.fonts.ready;
                fit();
                show(label.offsetHeight > (size.dataset.labelHeight - 10) * pixelsPerMm ? @json(trans('documents.workshop.design.overflow')) : '');
            });
            window.addEventListener('resize', fit);

            form.addEventListener('input', changed);
            // Names nobody changed follow the label language.
            const language = document.getElementById('design-language');
            let previousLanguage = language.value;
            language.addEventListener('input', function () {
                form.querySelectorAll('[data-standard]').forEach(function (input) {
                    const names = JSON.parse(input.dataset.standard);
                    if (names[language.value] && ['', names[previousLanguage]].includes(input.value.trim())) {
                        input.value = input.placeholder = names[language.value];
                    }
                });
                previousLanguage = language.value;
            });
            document.getElementById('design-font').addEventListener('change', function () {
                document.getElementById('design-font-upload').hidden = this.value !== 'custom';
            });
            rows.addEventListener('click', function (event) {
                const button = event.target.closest('button');
                if (!button) {
                    return;
                }
                const row = button.closest('tr');
                if (button.dataset.move === 'up' && row.previousElementSibling) {
                    row.previousElementSibling.before(row);
                } else if (button.dataset.move === 'down' && row.nextElementSibling) {
                    row.nextElementSibling.after(row);
                } else if ('remove' in button.dataset) {
                    row.remove();
                }
                button.focus();
                changed();
            });
            document.getElementById('design-add').addEventListener('click', function () {
                let number = 1;
                while (rows.querySelector('[data-key="custom_' + number + '"]')) {
                    number++;
                }
                rows.insertAdjacentHTML('beforeend', document.getElementById('design-extra').innerHTML.replaceAll('custom_0', 'custom_' + number));
                rows.lastElementChild.querySelector('input[type="text"]').focus();
                changed();
            });
            sizes.forEach(function (button) {
                button.addEventListener('click', function () {
                    size = button;
                    preview();
                });
            });
            document.getElementById('design-reset').addEventListener('submit', function (event) {
                if (!confirm(@json(trans('documents.workshop.design.reset_confirm')))) {
                    event.preventDefault();
                }
            });
            preview();
        })();
    </script>
@stop
