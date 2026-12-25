@php
    $layout = app(\App\Services\Documents\DocumentLayout::class);
    $header = $layout->headerConfig($document);
    $footer = $layout->footerConfig($document);
    $preview = ($editable ?? false) ? $layout->editablePreview($document) : ['header' => $layout->header($document), 'body' => $layout->body($document)];
    $snapshot = $document->templateVersion->snapshot;
    $font = $uploadedFont ?? app(\App\Services\Documents\DocumentFonts::class)->webFont($header);
    $family = ['dejavusans' => 'DejaVu Sans, sans-serif', 'dejavuserif' => 'DejaVu Serif, serif', 'dejavusansmono' => 'DejaVu Sans Mono, monospace', 'custom' => 'DocumentCustom, sans-serif'][$header['font_family']] ?? 'sans-serif';
    $rtl = $layout->isRtl($document);
    $counter = $layout->locale($document) === 'fa-IR' ? ', persian' : '';
@endphp
<!DOCTYPE html>
<html lang="{{ $layout->locale($document) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document->number }}</title>
    <style nonce="{{ csrf_token() }}">
        @if ($font)
        @font-face { font-family: DocumentCustom; src: url(data:font/ttf;base64,{{ $font }}) format('truetype'); }
        @endif
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font-family: {!! $family !!}; font-size: {{ (float) $header['font_size'] }}pt; line-height: {{ (float) $header['line_height'] }}; }
        .print-tools { padding: 14px; background: #fff; font: 14px sans-serif; }
        .print-tools button, .print-tools a { display: inline-block; margin: 4px; padding: 8px 12px; font: inherit; }
        .print-tools .unsaved, .print-tools [hidden] { display: none; }
        .has-changes .print-tools .unsaved { display: inline; color: #a94442; font-weight: bold; }
        .has-changes .print-tools a { pointer-events: none; opacity: .5; }
        #document-edit { margin-top: 10px; padding-top: 10px; border-top: 1px solid #ddd; }
        #document-edit label { display: inline-block; margin: 4px; }
        #document-edit label input { display: block; padding: 6px; font: inherit; }
        .message { margin: 4px; font-weight: bold; } .message.error { color: #a94442; }
        #asset-picker { position: absolute; z-index: 5; width: 340px; max-width: 95vw; max-height: 260px; overflow-y: auto; background: #fff; border: 1px solid #999; box-shadow: 0 3px 10px rgba(0, 0, 0, .25); font: 14px sans-serif; }
        #asset-picker strong, #asset-picker button { display: block; width: 100%; padding: 8px 10px; text-align: start; }
        #asset-picker button { border: 0; border-top: 1px solid #eee; background: none; font: inherit; cursor: pointer; }
        #asset-picker button:hover, #asset-picker button:focus { background: #3c8dbc; color: #fff; }
        tr.left-out td { opacity: .4; text-decoration: line-through; }
        [data-edit] { display: inline-block; min-width: 3em; min-height: 1.2em; background: #fff8d6; cursor: text; }
        .sheet { max-width: {{ ($snapshot['orientation'] ?? 'P') === 'L' ? 297 : 210 }}mm; margin: 20px auto; background: white; padding: 15mm; }
        .document-header { font-size: {{ (float) $header['header_size'] }}pt; margin-bottom: 12px; }
        .document-body { text-align: {{ $header['alignment'] }}; overflow-wrap: anywhere; }
        .document-footer { font-size: {{ (float) $footer['font_size'] }}pt; text-align: {{ $footer['alignment'] }}; margin-top: 12px; }
        table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; padding: 4px; } th { text-align: start; }
        .print-frame > thead > tr > td, .print-frame > tbody > tr > td, .print-frame > tfoot > tr > td { padding: 0; }
        table[border] { table-layout: fixed; }
        table[border] td, table[border] th { border: 1px solid #777; }
        .signature-block { break-inside: avoid; margin-top: 12px; }
        h1, h2, h3 { break-after: avoid; } pre { white-space: pre-wrap; } img { max-width: 100%; }
        @page {
            size: {{ $snapshot['page_size'] ?? 'A4' }} {{ ($snapshot['orientation'] ?? 'P') === 'L' ? 'landscape' : 'portrait' }};
            margin: 8mm {{ (float) $header['margin_right'] }}mm 8mm {{ (float) $header['margin_left'] }}mm;
            @if ($footer['show_footer'] && $footer['show_pages'])
            @bottom-{{ $rtl ? 'left' : 'right' }} { content: "{{ trans('documents.custom.page', [], $layout->locale($document)) }} " counter(page{{ $counter }}) "{{ trans('documents.custom.page_separator', [], $layout->locale($document)) }}" counter(pages{{ $counter }}); font-size: {{ (float) $footer['font_size'] }}pt; }
            @endif
        }
        @media print {
            body { background: white; }
            .print-tools, .screen-only { display: none; }
            [data-edit] { background: none; }
            .sheet { padding: 0; margin: 0; max-width: none; }
            .document-header { min-height: {{ (float) $header['margin_top'] - 8 }}mm; margin: 0; }
            .document-footer { min-height: {{ (float) $header['margin_bottom'] - 8 }}mm; margin: 0; padding-top: 4mm; }
            .print-frame > thead { display: table-header-group; }
            .print-frame > tfoot { display: table-footer-group; break-inside: avoid; }
            .footer-text { position: fixed; bottom: 0; left: 0; right: 0; }
        }
        @media screen and (max-width: 600px) { .sheet { padding: 16px; margin: 8px; overflow-x: auto; } }
    </style>
</head>
<body>
    <nav class="print-tools" lang="{{ app()->getLocale() }}" dir="{{ Helper::determineLanguageDirection() }}">
        <button id="print-document" type="button">{{ trans('documents.custom.web_print') }}</button>
        @if (!$isPreview)
            @if ($document->pdf_path)
                <a href="{{ route('documents.pdf', ['document' => $document, 'inline' => 1]) }}" target="_blank" rel="noopener">{{ trans('documents.general.print_pdf') }}</a>
                <a href="{{ route('documents.pdf', $document) }}">{{ trans('documents.general.download_pdf') }}</a>
            @endif
        @endif
        <span>{{ trans($isPreview ? 'documents.custom.sample_preview' : 'documents.custom.browser_print_help') }}</span>
        @if (session('success'))
            <p class="message" role="status">{{ session('success') }}</p>
        @endif
        @foreach (array_filter([session('error'), ...$errors->all()]) as $message)
            <p class="message error" role="alert">{{ $message }}</p>
        @endforeach
        @if (! $isPreview && ! $editable && auth()->user()->can('update', $document))
            <p class="message" role="status">{{ trans('documents.general.preview_locked') }}
                @can('create', \App\Models\Document::class)
                    <a href="{{ route('documents.create') }}">{{ trans('documents.general.create') }}</a>
                @endcan
            </p>
        @endif
        @if ($editable ?? false)
            <form id="document-edit" method="POST" action="{{ route('documents.fields', $document) }}">
                @csrf
                <input type="hidden" name="from_preview" value="1">
                @if ($header['show_assets'] && $document->items->count() > 1)
                    <input type="hidden" name="pick_assets" value="1">
                @endif
                <strong>{{ trans('documents.general.edit_document') }}</strong>
                <p>{{ trans('documents.general.edit_document_help') }}</p>
                @foreach (\App\Services\Documents\DocumentService::PERSON_FIELDS as $field => $personLabel)
                    <label>{{ trans($personLabel) }}
                        <input type="text" name="person[{{ $field }}]" value="{{ old('person.'.$field, $document->data['user.'.$field] ?? '') }}" maxlength="191" dir="auto" @required($field === 'name')>
                    </label>
                @endforeach
                <button type="submit">{{ trans('general.save') }}</button>
                <span class="unsaved" role="status">{{ trans('documents.general.save_before_print') }}</span>
            </form>
        @endif
    </nav>
    <main class="sheet">
        <table class="print-frame"><thead><tr><td>
            <header class="document-header">@if ($header['show_header']){!! $preview['header'] !!}@endif</header>
        </td></tr></thead><tfoot><tr><td>
            <footer class="document-footer"><div class="footer-text">@if ($footer['show_footer']){!! $layout->text($footer['text'], $document) !!}@endif</div></footer>
        </td></tr></tfoot><tbody><tr><td>
            <article class="document-body">{!! $preview['body'] !!}</article>
        </td></tr></tbody></table>
    </main>
    <script nonce="{{ csrf_token() }}">document.getElementById('print-document').addEventListener('click', async function () {
            @if ($editable ?? false)
                const response = await fetch(@js(route('documents.print-time', $document)), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('#document-edit [name="_token"]').value } });
                if (!response.ok) {
                    location.reload(); // Signed or changed by someone else in the meantime.
                    return;
                }
                const { time } = await response.json();
                document.querySelectorAll('[data-live="document.time"]').forEach(function (copy) { copy.textContent = time; });
            @endif
            await document.fonts.ready;
            window.print();
        });</script>
    @if ($editable ?? false)
    <script nonce="{{ csrf_token() }}">
        const form = document.getElementById('document-edit');
        const changed = function () {
            // Paper printed now would differ from the stored document.
            document.body.classList.add('has-changes');
            document.getElementById('print-document').disabled = true;
        };
        const showLive = function (key, value) {
            document.querySelectorAll('[data-live="' + key + '"]').forEach(function (copy) { copy.textContent = value; });
        };
        const firstItem = document.querySelector('[data-edit^="items["]')?.closest('tr');
        const showLiveCell = function (cell) {
            if (firstItem?.contains(cell)) {
                showLive('asset.' + cell.dataset.edit.match(/\[(\w+)\]$/)[1], cell.innerText.trim());
            }
        };
        form.addEventListener('input', function (event) {
            const person = event.target.name?.match(/^person\[(\w+)\]$/);
            if (person) {
                showLive('user.' + person[1], event.target.value);
            }
            changed();
        });
        document.querySelectorAll('input[form="document-edit"]').forEach(function (box) {
            box.addEventListener('change', function () {
                box.closest('tr').classList.toggle('left-out', !box.checked);
                changed();
            });
        });
        const setValue = function (name, value) {
            let input = form.elements[name];
            if (!input) {
                input = document.createElement('textarea');
                input.name = name;
                input.hidden = true;
                form.append(input);
            }
            input.value = value;
            changed();
        };

        // Assets from Snipe-IT, offered under the cell that is being edited.
        const picker = document.createElement('div');
        picker.id = 'asset-picker';
        picker.className = 'screen-only';
        picker.hidden = true;
        document.body.append(picker);
        let pickerField = null;
        let pickerTimer = null;
        const load = async function (url) {
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': form.elements._token.value } });
            return response.ok ? response.json() : {};
        };
        const plain = function (html) { return new DOMParser().parseFromString(html || '', 'text/html').body.textContent; };
        const closePicker = function () { clearTimeout(pickerTimer); picker.hidden = true; pickerField = null; };
        const useAsset = async function (id) {
            const row = pickerField.closest('tr');
            const itemId = pickerField.dataset.edit.match(/\d+/)[0];
            const asset = await load(@js(url('api/v1/hardware')) + '/' + id);
            if (!asset.id) {
                return;
            }
            const values = { asset_tag: asset.asset_tag, name: asset.name, model: asset.model?.name, manufacturer: asset.manufacturer?.name, serial: asset.serial, status: asset.status_label?.name, condition: '' };
            row.querySelectorAll('[data-edit]').forEach(function (cell) {
                cell.textContent = plain(values[cell.dataset.edit.match(/\[(\w+)\]$/)[1]]);
                form.elements[cell.dataset.edit]?.remove(); // The server copies these from the asset.
                showLiveCell(cell);
            });
            if (row === firstItem) {
                showLive('asset.default_location', plain(asset.rtd_location?.name));
            }
            setValue('swap[' + itemId + ']', asset.id);
            closePicker();
        };
        const openPicker = function (field, search) {
            clearTimeout(pickerTimer);
            pickerField = field;
            pickerTimer = setTimeout(async function () {
                const data = await load(@js(route('assets.selectlist')) + '?search=' + encodeURIComponent(search));
                if (pickerField !== field || !data.results?.length) {
                    picker.hidden = true;
                    return;
                }
                const heading = document.createElement('strong');
                heading.textContent = @js(trans('documents.general.pick_asset'));
                picker.replaceChildren(heading, ...data.results.map(function (asset) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dir = 'auto';
                    button.textContent = asset.text;
                    button.addEventListener('click', function () { useAsset(asset.id); });
                    return button;
                }));
                const place = field.closest('td').getBoundingClientRect();
                picker.hidden = false;
                picker.style.top = (window.scrollY + place.bottom) + 'px';
                picker.style.left = (window.scrollX + Math.max(0, Math.min(place.left, document.documentElement.clientWidth - picker.offsetWidth))) + 'px';
            }, 250);
        };
        document.addEventListener('focusin', function (event) {
            if (pickerField && event.target !== pickerField && !picker.contains(event.target)) {
                closePicker();
            }
        });
        document.addEventListener('mousedown', function (event) {
            if (pickerField && event.target !== pickerField && !picker.contains(event.target)) {
                closePicker();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (picker.hidden) {
                return;
            }
            if (event.key === 'Escape') {
                closePicker();
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const buttons = [...picker.querySelectorAll('button')];
                buttons[Math.max(0, Math.min(buttons.length - 1, buttons.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1)))].focus();
            }
        });

        document.querySelectorAll('[data-edit]').forEach(function (field) {
            const picksAsset = /^items.*\[(asset_tag|name|model|manufacturer|serial)\]$/.test(field.dataset.edit);
            if (picksAsset) {
                field.addEventListener('focus', function () { openPicker(field, ''); });
            }
            field.setAttribute('contenteditable', 'plaintext-only');
            if (!field.isContentEditable) {
                field.setAttribute('contenteditable', 'true'); // Firefox before 136
            }
            if (field.dataset.blank) {
                field.addEventListener('focus', function () {
                    if (field.textContent === field.dataset.blank) {
                        field.textContent = '';
                    }
                });
                field.addEventListener('blur', function () {
                    if (field.innerText.trim() === '') {
                        field.textContent = field.dataset.blank;
                    }
                });
            }
            field.addEventListener('input', function () {
                setValue(field.dataset.edit, field.innerText.trim());
                showLiveCell(field);
                if (picksAsset) {
                    openPicker(field, field.innerText.trim());
                }
            });
        });
    </script>
    @endif
</body>
</html>
