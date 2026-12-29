@php
    $isLegacy = $size === 'legacy';
    $isPreview = $maintenance === null;
    [$width, $height, $textSize] = $isLegacy ? \App\Services\Documents\WorkshopLabelDesign::LEGACY : \App\Services\Documents\WorkshopLabelDesign::SIZES[$size];
    $isCut = isset(\App\Services\Documents\WorkshopLabelDesign::CUT_SHEETS[$size]);
    [$labelWidth, $labelHeight] = $isCut ? \App\Services\Documents\WorkshopLabelDesign::SIZES[\App\Services\Documents\WorkshopLabelDesign::CUT_SHEETS[$size]] : [$width, $height];
    // The label keeps its own language, whatever language the person printing it uses.
    $language = $isLegacy ? 'fa-IR' : $design['language'];
    $label = fn (string $key) => trans('documents.workshop.'.$key, [], $language);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $language === 'fa-IR' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label('title') }} {{ $values['asset_tag'] }}</title>
    <style nonce="{{ csrf_token() }}">
        @if ($font)
        @font-face { font-family: DocumentCustom; src: url(data:font/ttf;base64,{{ $font }}) format('truetype'); }
        @endif
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #000; font: 11pt/1.5 {!! \App\Services\Documents\WorkshopLabelDesign::FONTS[$design['font_family']] !!}; }
        .print-tools { padding: 14px; background: #fff; }
        .print-tools button, .print-tools a { display: inline-block; padding: 8px 12px; font: inherit; }
        .print-tools a[aria-current] { font-weight: bold; text-decoration: none; color: inherit; }
        .print-warning { margin-top: 8px; padding: 8px 12px; border-inline-start: 4px solid #b45309; background: #fef3c7; color: #000; }
        .label { width: {{ $labelWidth - 10 }}mm; max-width: 100%; min-height: {{ $labelHeight - 11 }}mm; margin: 5mm auto; padding: 1em 1.4em; font-size: {{ $textSize * $design['text_scale'] / 100 }}pt; background: #fff; border: 1.5pt solid {{ $design['color'] }}; border-radius: 3mm; display: flex; flex-direction: column; break-inside: avoid; }
        .label header { display: flex; justify-content: space-between; align-items: center; gap: 1.5em; padding-bottom: .7em; border-bottom: 1.5pt solid {{ $design['color'] }}; }
        .label h1 { margin: 0; color: {{ $design['color'] }}; overflow-wrap: anywhere; font-size: 1.8em; line-height: 1.3; }
        .label header img { max-width: 10em; max-height: 3.8em; }
        .label .asset-section { flex: 1 0 auto; display: flex; flex-direction: column; }
        @if ($design['layout'] === 'center')
        .label .asset-section { text-align: center; }
        @endif
        .label .row { display: flex; border-bottom: .5pt solid #999; }
        .label .row:last-child { border-bottom: 0; }
        .label .row.tall { flex: 1 0 auto; min-height: 6em; }
        .label dl { margin: 0; flex: none; padding: .4em .8em .5em; border-inline-start: .5pt solid #999; min-width: 0; }
        .label dl:first-child { border-inline-start: 0; padding-inline-start: 0; }
        .label dt { font-size: .82em; color: #444; }
        .label dd { margin: 0; min-height: 1.5em; font-size: 1.1em; overflow-wrap: anywhere; }
        .label .large { font-size: 1.55em; line-height: 1.3; font-weight: bold; }
        .label .strong { font-weight: bold; }
        .label .text { white-space: pre-line; font-size: 1em; }
        [data-field] { white-space: pre-wrap; }
        [data-field]:empty { display: inline-block; min-width: 25mm; min-height: 1.2em; }
        .label dd [data-field]:empty { min-width: 100%; }
        @if ($isCut)
        /* Half a millimetre short of the paper, so rounding never adds an empty page. */
        .cut-sheet { position: relative; display: grid; grid-template: repeat(2, minmax({{ $height / 2 - .25 }}mm, auto)) / repeat(2, minmax(0, 1fr)); width: {{ $width }}mm; max-width: 100%; margin: {{ $isPreview ? 0 : 5 }}mm auto; background: #fff; }
        .cut-cell { padding: 5mm; }
        .cut-cell .label { margin: 0 auto; }
        .cut-cell:nth-child(odd) { border-inline-end: .75pt dashed #666; }
        .cut-cell:nth-child(-n+2) { border-bottom: .75pt dashed #666; }
        .cut-mark { position: absolute; left: 6mm; top: 50%; transform: translateY(-50%); font: 12pt/1 'DejaVu Sans', 'Segoe UI Symbol', sans-serif; color: #666; }
        .cut-mark-top { left: 50%; top: 6mm; transform: translate(-50%, -50%) rotate(90deg); }
        @endif
        @if (! $isPreview)
        @media screen {
            [data-field] { cursor: text; border-radius: 2px; background: #fff8d6; }
            [data-field]:hover, [data-field]:focus { outline: 2px solid #3c8dbc; }
        }
        @endif
        @page { size: {{ $width }}mm {{ $height }}mm; margin: {{ $isCut ? 0 : 5 }}mm; }
        @media print { body { background: #fff; } .print-tools { display: none; } .label, .cut-sheet { margin: 0; } [data-field]:focus { outline: 0; } }
    </style>
</head>
<body>
    @if (! $isPreview)
    <nav class="print-tools" lang="{{ app()->getLocale() }}" dir="{{ Helper::determineLanguageDirection() }}">
        <button id="print-label" type="button">{{ trans('documents.workshop.print_action') }}</button>
        <button id="reset-label" type="button">{{ trans('documents.workshop.reset') }}</button>
        <span>{{ trans('documents.workshop.size') }}:</span>
        @foreach ([...array_keys(\App\Services\Documents\WorkshopLabelDesign::SIZES), 'legacy'] as $option)
            <a href="?{{ \Illuminate\Support\Arr::query(['size' => $option] + request()->query()) }}" @if ($option === $size) aria-current="page" @endif>{{ trans('documents.workshop.'.$option) }}</a>
        @endforeach
        @can('update', \App\Models\DocumentTemplate::class)
            <a href="{{ route('documents.workshop-label.edit') }}">{{ trans('documents.workshop.design.edit') }}</a>
        @endcan
        <div>{{ trans('documents.workshop.edit_help') }}</div>
        <div role="status">
            <div id="label-overflow" class="print-warning" hidden>{{ trans('documents.workshop.overflow') }}</div>
            <div id="label-no-phone" class="print-warning" hidden>{{ trans('documents.workshop.no_phone') }}</div>
        </div>
    </nav>
    @endif
    @if ($isLegacy)
        @include('maintenances.workshop-label-legacy')
    @else
    @if ($isCut)<div class="cut-sheet">@endif
    @foreach (range(1, $isCut ? 4 : 1) as $copy)
    @if ($isCut)<div class="cut-cell">@endif
    <section class="label">
        <header>
            <h1 data-field="title">{{ $design['title'] ?? $label('title') }}</h1>
            @if (! $design['show_logo'])
            @elseif ($snipeSettings->acceptance_pdf_logo ?: $snipeSettings->logo)
                <img src="{{ Storage::disk('public')->url($snipeSettings->acceptance_pdf_logo ?: $snipeSettings->logo) }}" alt="{{ $snipeSettings->site_name }}">
            @else
                <bdi>{{ $snipeSettings->site_name }}</bdi>
            @endif
        </header>
        <div class="asset-section" @if (in_array($design['layout'], ['ltr', 'rtl'], true)) dir="{{ $design['layout'] }}" @endif>
        @foreach (\App\Services\Documents\WorkshopLabelDesign::rows($design, $size) as $row)
            <div @class(['row', 'tall' => $row['tall']])>
                @foreach ($row['cells'] as $cell)
                    <dl style="width: {{ $cell['percent'] }}%">
                        <dt><bdi data-field="label-{{ $cell['key'] }}">{{ $cell['label'] ?? $label($cell['key']) }}</bdi></dt>
                        <dd @class(['large' => $cell['large'], 'strong' => $cell['key'] === 'fault', 'text' => ! isset($values[$cell['key']])])><bdi data-field="{{ $cell['key'] }}">{{ $values[$cell['key']] ?? '' }}</bdi></dd>
                        @if ($cell['key'] === 'fault')
                            <dd class="text"><bdi data-field="fault_notes">{{ $values['fault_notes'] }}</bdi></dd>
                        @endif
                    </dl>
                @endforeach
            </div>
        @endforeach
        </div>
    </section>
    @if ($isCut)</div>@endif
    @endforeach
    @if ($isCut)<span class="cut-mark" aria-hidden="true">&#9986;</span><span class="cut-mark cut-mark-top" aria-hidden="true">&#9986;</span></div>@endif
    @endif
    @if (! $isPreview)
    <script nonce="{{ csrf_token() }}">
        // Edits live in this tab only, so they survive a change of paper size but never touch the record.
        const storageKey = 'workshop-label-{{ $maintenance->id }}';
        const edits = JSON.parse(sessionStorage.getItem(storageKey) || '{}');
        const fields = document.querySelectorAll('[data-field]');

        const sheets = document.querySelectorAll('.label, .legacy-label');
        const phone = document.querySelector('[data-field="contact_phone"]');

        // Long texts shrink the print by up to a fifth, to stay on one page. Past that it keeps its size and says so.
        function check() {
            const pixelsPerMm = 96 / 25.4;
            const room = ({{ $labelHeight }} - 10 {{ $isLegacy ? '- 10' : '' }}) * pixelsPerMm - 1;
            const resize = function (size, maxWidth) {
                sheets.forEach(function (sheet) {
                    sheet.style.fontSize = size;
                    sheet.style.maxWidth = maxWidth;
                });
            };
            const fits = function (percent) {
                // Measured at paper width, also on a screen that is narrower than the paper.
                resize({{ $textSize * ($isLegacy ? 100 : $design['text_scale']) / 100 }} * percent / 100 + 'pt', 'none');
                return sheets[{{ $isLegacy ? 1 : 0 }}].getBoundingClientRect().bottom - sheets[0].getBoundingClientRect().top <= room;
            };
            const percent = [100, 95, 90, 85, 80].find(fits);
            resize({{ $textSize * ($isLegacy ? 100 : $design['text_scale']) / 100 }} * (percent || 100) / 100 + 'pt', '');
            document.getElementById('label-overflow').hidden = percent !== undefined;
            document.getElementById('label-no-phone').hidden = !phone || phone.textContent.trim() !== '';
        }

        fields.forEach(function (field) {
            const name = field.dataset.field;
            if (name in edits) {
                field.textContent = edits[name];
            }
            field.setAttribute('contenteditable', 'plaintext-only');
            if (!field.isContentEditable) {
                field.setAttribute('contenteditable', 'true'); // Firefox before 136
            }
            field.addEventListener('input', function () {
                edits[name] = field.innerText.trim() === '' ? '' : field.innerText;
                if (edits[name] === '') {
                    field.textContent = '';
                }
                fields.forEach(function (copy) {
                    if (copy !== field && copy.dataset.field === name) {
                        copy.textContent = edits[name];
                    }
                });
                sessionStorage.setItem(storageKey, JSON.stringify(edits));
                check();
            });
        });

        // Once the logo and the font are there, since both change the height.
        window.addEventListener('load', async function () { await document.fonts.ready; check(); });
        document.getElementById('reset-label').addEventListener('click', function () {
            sessionStorage.removeItem(storageKey);
            location.reload();
        });
        document.getElementById('print-label').addEventListener('click', async function () { await document.fonts.ready; window.print(); });
    </script>
    @endif
</body>
</html>
