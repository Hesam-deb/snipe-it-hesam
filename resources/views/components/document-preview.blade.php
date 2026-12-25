@props(['url', 'form' => null])
{{-- Shows the printed page with sample data. With a form id, it follows the unsaved changes in that form. --}}
<div class="box box-default document-preview">
    <div class="box-header with-border">
        <h3 class="box-title">{{ trans('documents.general.live_preview') }}</h3>
    </div>
    <div class="box-body">
        <div id="document-preview-message" class="alert alert-warning" role="status" hidden></div>
        <div class="document-preview-page">
            {{-- No scripts run in here. allow-same-origin only lets this page measure the document. --}}
            <iframe id="document-preview" sandbox="allow-same-origin" title="{{ trans('documents.general.live_preview') }}"></iframe>
        </div>
    </div>
</div>
<style nonce="{{ csrf_token() }}">
    .document-preview-page { direction: ltr; overflow: auto; background: #e9ecef; max-height: calc(100vh - 160px); min-height: 200px; }
    .document-preview-page iframe { border: 0; display: block; transform-origin: 0 0; }
</style>
<script nonce="{{ csrf_token() }}">
    (function () {
        const form = document.getElementById(@json($form));
        const frame = document.getElementById('document-preview');
        const message = document.getElementById('document-preview-message');
        let pending;
        let timer;
        let shownWidth;

        function show(text) {
            message.textContent = text;
            message.hidden = text === '';
        }

        function fit() {
            const sheet = frame.contentDocument && frame.contentDocument.querySelector('.sheet');
            const available = frame.parentElement.clientWidth;
            if (!sheet || !available) {
                return;
            }
            shownWidth = available;
            const width = parseFloat(frame.contentWindow.getComputedStyle(sheet).maxWidth);
            frame.style.width = width + 'px';
            frame.style.height = '0';
            const height = frame.contentDocument.documentElement.scrollHeight;
            const scale = Math.min(1, available / width);
            frame.style.height = height + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            // The scaled page still takes its full size in the layout, so take the difference away.
            frame.style.marginBottom = height * (scale - 1) + 'px';
            frame.style.marginRight = width * (scale - 1) + 'px';
        }

        async function preview() {
            if (pending) {
                pending.abort();
            }
            const request = pending = new AbortController();
            const options = {signal: request.signal, headers: {Accept: 'application/json'}};
            if (form) {
                options.method = 'POST';
                options.body = new FormData(form);
                form.querySelectorAll('[data-preview-default]').forEach(function (input) {
                    if (!input.value.trim()) {
                        options.body.set(input.name, input.dataset.previewDefault);
                    }
                });
            }
            try {
                const response = await fetch(@json($url), options);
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
                    show('');
                    frame.srcdoc = html;
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    show(@json(trans('documents.general.preview_failed')));
                }
            }
        }

        frame.addEventListener('load', async function () {
            const page = frame.contentDocument;
            const sheet = page.querySelector('.sheet');
            if (!sheet) {
                return;
            }
            page.querySelector('.print-tools').remove();
            sheet.style.margin = '0';
            await page.fonts.ready;
            fit();
        });
        // Also covers the sidebar opening and closing, which does not resize the window.
        new ResizeObserver(function () {
            if (frame.parentElement.clientWidth !== shownWidth) {
                fit();
            }
        }).observe(frame.parentElement);
        if (form) {
            form.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(preview, 400);
            });
        }
        preview();
    })();
</script>
