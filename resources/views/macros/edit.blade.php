@extends('layouts/default')

@section('title')
    {{ trans('macros.title') }}
    @parent
@stop

@push('css')
    <style>
        .macro-card { position: relative; }
        .macro-card summary { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; min-height: 52px; padding: 10px; padding-inline-end: 130px; cursor: pointer; }
        .macro-card summary::before { content: "\25B8"; }
        [dir="rtl"] .macro-card summary::before { content: "\25C2"; }
        .macro-card details[open] summary::before { content: "\25BE"; }
        .macro-steps { display: flex; flex-wrap: wrap; gap: 0 6px; }
        .macro-arrow::before { content: "\2192"; }
        [dir="rtl"] .macro-arrow::before { content: "\2190"; }
        .macro-tools { position: absolute; top: 11px; inset-inline-end: 10px; }
        .macro-card fieldset { margin-bottom: 15px; }
        .macro-card legend { margin-bottom: 10px; font-size: 16px; color: inherit; }
        .macro-card select, .macro-card select option { background-color: var(--box-bg, #fff) !important; color: var(--color-fg, #373636) !important; }
        .macro-colors label { margin-inline-end: 4px; }
    </style>
@endpush

@section('content')
    @php
        $cards = array_values(array_filter((array) old('macros', $macros), 'is_array'));
    @endphp
    <x-container class="col-lg-10 col-lg-offset-1 col-md-12">
        <form id="macros" method="POST" action="{{ route('macros.update') }}" autocomplete="off">
            @csrf
            @method('PUT')
            <p class="help-block">{{ trans('macros.help') }}</p>
            @error('macros')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

            <div id="macro-cards">
                @foreach ($cards as $i => $macro)
                    @include('macros.card')
                @endforeach
            </div>
            <p id="macro-empty" class="text-center text-muted" hidden>{{ trans('macros.empty') }}</p>
            <template id="macro-blank">
                @include('macros.card', ['i' => '__i__', 'macro' => ['name' => '']])
            </template>

            <button type="button" id="macro-add" class="btn btn-default"><x-icon type="plus"/> {{ trans('macros.add') }}</button>
            <button type="submit" class="btn btn-success pull-right">{{ trans('general.save') }}</button>
        </form>
    </x-container>
@stop

@section('moar_scripts')
    <script nonce="{{ csrf_token() }}">
        (function () {
            const cards = document.getElementById('macro-cards');
            const add = document.getElementById('macro-add');
            const unnamed = @json(trans('macros.unnamed'));
            let next = cards.children.length;

            // The closed card shows the button and what it does, as set right now.
            function refresh(card) {
                const field = function (name) { return card.querySelector('[data-field="' + name + '"]'); };
                const chosen = function (name) { return field(name).selectedOptions[0].text.trim(); };
                const maintenance = field('maintenance').value;
                const steps = [];
                if (field('checkin').checked) { steps.push(field('checkin').dataset.step); }
                if (field('location').value) { steps.push(chosen('location')); }
                if (field('status').value) { steps.push(chosen('status')); }
                if (maintenance !== 'none') { steps.push(chosen('maintenance')); }
                card.querySelector('.macro-steps').replaceChildren(...steps.flatMap(function (step, index) {
                    // Every name and arrow on its own, so English and Persian names keep their order.
                    const item = document.createElement('bdi');
                    item.textContent = step;
                    const arrow = document.createElement('span');
                    arrow.className = 'macro-arrow';
                    return index ? [arrow, item] : [item];
                }));
                card.querySelector('.macro-button').className = 'macro-button btn btn-sm btn-' + card.querySelector('[data-color]:checked').value;
                card.querySelector('.macro-button bdi').textContent = field('name').value.trim() || unnamed;
                card.querySelector('.macro-opens').hidden = maintenance !== 'open';
                field('type').required = maintenance === 'open';
            }

            function count() {
                document.getElementById('macro-empty').hidden = cards.children.length > 0;
                add.disabled = cards.children.length >= {{ \App\Services\AssetMacros::MAX }};
            }

            cards.addEventListener('input', function (event) { refresh(event.target.closest('.macro-card')); });
            cards.addEventListener('click', function (event) {
                const button = event.target.closest('[data-do]');
                if (!button) {
                    return;
                }
                const card = button.closest('.macro-card');
                if (button.dataset.do === 'up' && card.previousElementSibling) {
                    card.previousElementSibling.before(card);
                } else if (button.dataset.do === 'down' && card.nextElementSibling) {
                    card.nextElementSibling.after(card);
                } else if (button.dataset.do === 'remove') {
                    card.remove();
                    add.focus();
                    count();
                    return;
                }
                button.focus();
            });
            add.addEventListener('click', function () {
                cards.insertAdjacentHTML('beforeend', document.getElementById('macro-blank').innerHTML.replaceAll('__i__', next++));
                const card = cards.lastElementChild;
                $(card).find('.select2').select2();
                refresh(card);
                count();
                card.querySelector('[data-field="name"]').focus();
            });
            // A browser cannot point at an empty required field inside a closed card.
            document.getElementById('macros').addEventListener('invalid', function (event) {
                event.target.closest('details').open = true;
            }, true);

            Array.from(cards.children).forEach(refresh);
            count();
        })();
    </script>
@stop
