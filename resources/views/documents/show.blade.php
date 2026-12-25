@extends('layouts/default')

@section('title')
    {{ $document->number }}
    @parent
@stop

@push('css')
    <link rel="stylesheet" href="{{ url('css/signature-pad.min.css') }}">
    <style>
        #signature-pad { padding: 16px; height: auto; min-width: 0; margin: 0; }
        #signature-pad .m-signature-pad--body { position: relative; top: auto; bottom: auto; width: 100%; height: 160px; }
        #signature-pad .m-signature-pad--footer { position: relative; left: auto; right: auto; bottom: auto; height: auto; }
        .document-signer { display: flex; gap: 10px; padding: 8px 0; border-bottom: 1px solid rgba(128, 128, 128, .25); }
        summary { display: list-item; cursor: pointer; }
        #sign-form { margin-top: 16px; }
        #sign-form .btn-group { display: flex; margin-bottom: 12px; }
        #sign-form .btn-group .btn { flex: 1; white-space: normal; }
        .document-terms { overflow-wrap: anywhere; }
        .document-terms table { width: 100%; border-collapse: collapse; }
        .document-terms td, .document-terms th { border: 1px solid #ddd; padding: 6px; }
        .document-terms h1 { font-size: 20px; } .document-terms h2 { font-size: 17px; } .document-terms h3 { font-size: 15px; }
        .document-checkbox.document-checkbox { display: flex; align-items: center; gap: 8px; padding: 0; }
        .document-checkbox input[type="checkbox"] { position: static; margin: 0; flex: none; }
    </style>
@endpush

@section('header_right')
    @can('download', $document)
        @if ($document->pdf_path)
            <a href="{{ route('documents.pdf', ['document' => $document, 'inline' => 1]) }}" class="btn btn-primary" target="_blank" rel="noopener"><i class="fa fa-print" aria-hidden="true"></i> {{ trans('documents.general.print_pdf') }}</a>
            <a href="{{ route('documents.pdf', $document) }}" class="btn btn-default"><x-icon type="download" /> {{ trans('documents.general.download_pdf') }}</a>
        @endif
        <a href="{{ route('documents.web-print', $document) }}" class="btn btn-default" target="_blank" rel="noopener">{{ trans('documents.custom.web_print') }}</a>
    @endcan
@stop

@section('content')
    @php
        $layout = app(\App\Services\Documents\DocumentLayout::class);
        $version = $document->templateVersion;
        $canSign = fn ($role, $method) => auth()->user()->can('signRole', [$document, $role, $method]);
        $openRoles = $document->isImmutable() || auth()->user()->cannot('sign', $document) ? [] : array_filter(
            array_diff($progress['required'], $progress['obtained']),
            fn ($role) => $canSign($role, 'digital') || $canSign($role, 'printed')
        );
        $pickAssets = in_array('employee', $openRoles, true) && ! $progress['obtained'] && $document->items->count() > 1;
        $signInPlace = (int) session('sign_in_place_document_id') === (int) $document->id && in_array('employee', $openRoles, true);
    @endphp

    <div class="row">
        <div class="col-md-7">
            <div class="box box-default">
                <div class="box-body">
                    <p>
                        <x-document-status :status="$document->status" :expired="(bool) $document->replaced_by_id" />
                        {{ trans('documents.types.'.$document->type) }} · {{ $version?->snapshotField('name') }} (v{{ $version?->version }})
                    </p>
                    <h3 style="margin: 8px 0;">
                        @if ($document->assignedTo)
                            <a href="{{ route('users.show', $document->assignedTo) }}">{{ $document->assignedTo->present()->fullName }}</a>
                        @endif
                    </h3>
                    <p class="text-muted">{{ trans('general.created_at') }}: {{ $document->created_at }} ({{ \App\Support\Jalali\Jalali::format($document->created_at, 'Y/m/d') }})</p>
                    @if ($document->notes)
                        <p style="white-space: pre-wrap;"><strong>{{ trans('documents.general.notes') }}:</strong> {{ $document->notes }}</p>
                    @endif
                    @if ($document->replacedBy)
                        <p><strong>{{ trans('documents.general.replaced_by', ['number' => $document->replacedBy->number]) }}</strong> <a href="{{ route('documents.show', $document->replacedBy) }}">{{ trans('general.view') }}</a></p>
                    @endif
                    @if ($document->cancel_reason)
                        <p class="text-danger"><strong>{{ trans('documents.general.cancel_reason') }}:</strong> {{ $document->cancel_reason }}</p>
                    @endif
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">{{ trans('documents.general.assets') }} ({{ $document->items->count() }})</h3></div>
                <div class="box-body table-responsive">
                    @if ($pickAssets)
                        <p>{{ trans('documents.general.pick_assets_help') }}</p>
                        <input type="hidden" name="pick_assets" value="1" form="sign-form">
                        <x-form.error name="asset_ids" />
                    @endif
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                @if ($pickAssets)<th scope="col">{{ trans('documents.general.sign') }}</th>@endif
                                <th scope="col">{{ trans('general.asset_tag') }}</th>
                                <th scope="col">{{ trans('general.name') }}</th>
                                <th scope="col">{{ trans('admin/hardware/form.model') }}</th>
                                <th scope="col">{{ trans('admin/hardware/form.serial') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($document->items as $item)
                                <tr>
                                    @if ($pickAssets)
                                        <td><input type="checkbox" name="asset_ids[]" value="{{ $item->item_id }}" form="sign-form" checked aria-label="{{ trans('documents.general.sign') }} {{ $item->asset_tag }}"></td>
                                    @endif
                                    <td><a href="{{ route('hardware.show', $item->item_id) }}">{{ $item->asset_tag }}</a></td>
                                    <td>{{ $item->name }} @if ($item->snapshot['is_new'] ?? false)<span class="label label-primary">{{ trans('documents.general.new_item') }}</span>@endif</td>
                                    <td>{{ $item->model_name }}</td>
                                    <td>{{ $item->serial }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-muted small">{{ trans('documents.general.inventory_help') }}</p>
                </div>
            </div>

            @php $emptyFields = $document->isImmutable() || $progress['obtained'] ? [] : $layout->emptyFields($document); @endphp
            @if ($emptyFields && auth()->user()->can('update', $document))
                <form method="POST" action="{{ route('documents.fields', $document) }}" class="box box-default">
                    @csrf
                    <div class="box-header with-border"><h3 class="box-title">{{ trans('documents.custom.fields') }}</h3></div>
                    <div class="box-body">
                        <p>{{ trans('documents.general.fields_help') }}</p>
                        @foreach ($emptyFields as $key => $label)
                            @php $field = substr($key, 6); @endphp
                            <div class="form-group">
                                <label for="{{ $field }}">{{ $label }}</label>
                                <textarea id="{{ $field }}" name="fields[{{ $field }}]" class="form-control" dir="auto" rows="1" maxlength="1000">{{ old('fields.'.$field, $document->data[$key] ?? '') }}</textarea>
                                <x-form.error :name="'fields.'.$field" />
                            </div>
                        @endforeach
                        <button type="submit" class="btn btn-default">{{ trans('general.save') }}</button>
                    </div>
                </form>
            @endif

            @if ($version?->eula_enabled)
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title">{!! $layout->text($version->eula_title ?: trans('documents.general.eula'), $document) !!}</h3>
                        <span class="text-muted small">{{ trans('documents.general.version') }} {{ $version->eula_version }}</span>
                    </div>
                    <div class="box-body document-terms" dir="auto">{!! $layout->terms($document) !!}</div>
                </div>
            @endif
        </div>

        <div class="col-md-5">
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">{!! $layout->text(($version?->snapshot['signature_config']['heading'] ?? null) ?: trans('documents.general.signatures'), $document) !!}</h3>
                    <bdi dir="ltr" class="pull-right text-muted">{{ count(array_intersect($progress['required'], $progress['obtained'])) }} / {{ count($progress['required']) }}</bdi>
                </div>
                <div class="box-body">
                    @if ($version?->snapshot['signature_config']['instructions'] ?? null)
                        <p>{!! $layout->text($version->snapshot['signature_config']['instructions'], $document) !!}</p>
                    @endif
                    @foreach ($progress['required'] as $role)
                        @php $signature = $document->signatures->firstWhere('role', $role); @endphp
                        <div class="document-signer">
                            <i class="fa fa-fw {{ $signature ? 'fa-check-circle text-success' : 'fa-clock text-muted' }}" aria-hidden="true" style="margin-top: 4px;"></i>
                            <div>
                                <strong>{{ $layout->roleLabel($document, $role) }}</strong>
                                <div class="text-muted">
                                    @if ($signature)
                                        {{ $signature->signer_name }} · {{ trans('documents.general.'.$signature->method) }} · {{ $signature->signed_at }}
                                    @else
                                        {{ trans('documents.general.awaiting_signature') }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach

                    @if ($signInPlace)
                        <p class="alert alert-info">{{ trans('documents.general.sign_in_place', ['name' => $document->assignedTo?->display_name]) }}</p>
                    @endif
                    @if ($openRoles)
                        <form method="POST" action="{{ route('documents.sign', $document) }}" id="sign-form">
                            @csrf
                            <input type="hidden" name="method" value="digital" id="sign-method">
                            {{-- One possible signer needs no choice. --}}
                            <div class="form-group" @if (count($openRoles) === 1) hidden @endif>
                                <label for="role">{{ trans('documents.general.signing_as') }}</label>
                                <select class="form-control" name="role" id="role">
                                    @foreach ($openRoles as $role)
                                        <option value="{{ $role }}" data-digital="{{ $canSign($role, 'digital') ? 1 : 0 }}" data-printed="{{ $canSign($role, 'printed') ? 1 : 0 }}">{{ $layout->roleLabel($document, $role) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="btn-group" role="group" aria-label="{{ trans('documents.general.method') }}">
                                <button type="button" class="btn btn-default" data-sign-mode="digital">{{ trans('documents.general.sign_on_screen') }}</button>
                                <button type="button" class="btn btn-default" data-sign-mode="printed">{{ trans('documents.general.signed_on_paper') }}</button>
                            </div>

                            <div id="sign-digital">
                                <div id="signature-pad" class="m-signature-pad">
                                    <div class="m-signature-pad--body">
                                        <canvas style="width:100%; height:160px; touch-action:none;" aria-label="{{ trans('documents.general.sign_digital') }}"></canvas>
                                        <input type="hidden" name="signature" id="signature_output">
                                    </div>
                                    <div class="m-signature-pad--footer" style="margin-top: 8px;">
                                        <button type="button" class="btn btn-sm btn-default" id="clear_button">{{ trans('general.clear_signature') }}</button>
                                    </div>
                                </div>
                                @if ($version?->eula_enabled)
                                    <div class="checkbox">
                                        <label class="document-checkbox"><input type="checkbox" name="agree_terms" id="agree_terms" value="1"> {{ trans('documents.general.agree_terms') }}</label>
                                    </div>
                                @endif
                                <button type="submit" class="btn btn-success btn-block">{{ trans('documents.general.save_signature') }}</button>
                            </div>
                            <div id="sign-printed" hidden>
                                <p>{{ trans('documents.general.paper_help') }}</p>
                                <button type="submit" class="btn btn-success btn-block">{{ trans('documents.general.paper_signature') }}</button>
                            </div>
                            <x-form.error name="agree_terms" />
                            <x-form.error name="signature" />
                        </form>
                    @endif
                </div>
            </div>

            @if (! $document->isImmutable() && auth()->user()->canAny(['update', 'cancel'], $document))
                <div class="box box-default">
                    <div class="box-body">
                        @can('update', $document)
                            @if ($document->status === 'generated')
                                <form method="POST" action="{{ route('documents.pending', $document) }}" style="margin-bottom: 10px;">
                                    @csrf
                                    <button type="submit" class="btn btn-default btn-sm">{{ trans('documents.general.pending_action') }}</button>
                                </form>
                            @endif
                        @endcan
                        @can('cancel', $document)
                            <details>
                                <summary class="text-danger">{{ trans('documents.general.cancel') }}</summary>
                                <form method="POST" action="{{ route('documents.cancel', $document) }}" style="margin-top: 10px;">
                                    @csrf
                                    <p class="help-block">{{ trans('documents.general.cancel_help') }}</p>
                                    <div class="form-group">
                                        <label for="cancel_reason">{{ trans('documents.general.cancel_reason') }}</label>
                                        <input id="cancel_reason" type="text" name="cancel_reason" class="form-control" maxlength="191" required>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-sm">{{ trans('documents.general.cancel') }}</button>
                                </form>
                            </details>
                        @endcan
                    </div>
                </div>
            @endif

            <div class="box box-default">
                <div class="box-body">
                    <details>
                        <summary>{{ trans('documents.general.audit_trail') }} ({{ $logs->count() }})</summary>
                        <table class="table table-condensed" style="margin-top: 10px;">
                            <thead>
                                <tr><th>{{ trans('general.date') }}</th><th>{{ trans('general.action') }}</th><th>{{ trans('documents.general.recorded_by') }}</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($logs as $log)
                                    <tr>
                                        <td>{{ $log->created_at }}</td>
                                        <td>{{ $log->action_type }}</td>
                                        <td>{{ $log->adminuser?->present()->fullName }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($document->pdf_sha256)
                            <p>{{ trans('documents.general.sha256') }}: <code style="word-break: break-all; white-space: normal;">{{ $document->pdf_sha256 }}</code></p>
                        @endif
                    </details>
                </div>
            </div>
        </div>
    </div>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        $(function () {
            var wrapper = document.getElementById("signature-pad");
            if (!wrapper) { return; }

            var canvas = wrapper.querySelector("canvas"),
                signaturePad = new SignaturePad(canvas);

            var resizeCanvas = function () {
                if (!canvas.offsetWidth || !canvas.offsetHeight) { return; }
                var saved = document.createElement('canvas');
                saved.width = canvas.width;
                saved.height = canvas.height;
                saved.getContext('2d').drawImage(canvas, 0, 0);
                var width = canvas.offsetWidth;
                var height = canvas.offsetHeight;
                var ratio = Math.min(Math.max(window.devicePixelRatio || 1, 1), 1200 / width, 500 / height);
                canvas.width = Math.floor(width * ratio);
                canvas.height = Math.floor(height * ratio);
                canvas.getContext('2d').scale(ratio, ratio);
                canvas.getContext('2d').drawImage(saved, 0, 0, width, height);
            };
            window.addEventListener('resize', resizeCanvas);
            resizeCanvas();

            $('#clear_button').on("click", function () { signaturePad.clear(); });

            var method = document.getElementById('sign-method');
            var modes = $('[data-sign-mode]');
            function setMode(mode) {
                method.value = mode;
                modes.each(function () {
                    var on = $(this).data('sign-mode') === mode;
                    $(this).toggleClass('active', on).attr('aria-pressed', on);
                });
                $('#sign-digital').prop('hidden', mode !== 'digital');
                $('#sign-printed').prop('hidden', mode !== 'printed');
                resizeCanvas();
            }
            function updateRole() {
                var role = $('#role option:selected');
                modes.each(function () { $(this).toggle(role.data($(this).data('sign-mode')) === 1); });
                setMode(role.data(method.value) === 1 ? method.value : (role.data('digital') === 1 ? 'digital' : 'printed'));
            }
            modes.on('click', function () { setMode($(this).data('sign-mode')); });
            $('#role').on('change', updateRole);
            updateRole();

            $('#sign-form').on('submit', function () {
                if (method.value === 'printed') {
                    $('#signature_output').val('');
                    return true;
                }
                if (signaturePad.isEmpty()) {
                    alert(@json(trans('documents.general.signature_required')));
                    return false;
                }
                if ($('#agree_terms').length && !$('#agree_terms').is(':checked')) {
                    alert(@json(trans('documents.general.agree_required')));
                    $('#agree_terms').focus();
                    return false;
                }
                $('#signature_output').val(signaturePad.toDataURL('image/png'));
            });
        });
    </script>
@stop
