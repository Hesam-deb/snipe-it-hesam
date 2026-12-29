@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ trans('general.calendar') }}
    @parent
@stop

{{-- Page content --}}
@section('content')
    <x-container>
        <x-box name="calendar" class="no-header">
            <div id="calendar-truncation-banner" class="alert alert-warning" role="alert" style="display:none;" aria-live="polite">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <span id="calendar-truncation-banner-message"></span>
            </div>
            <div id="calendar"></div>
            @if (\App\Support\Jalali\Jalali::isJalaliFormat($snipeSettings->date_display_format))
                {{-- FullCalendar prints the 1st of a Gregorian month in bold; that means nothing in a Jalali grid. --}}
                <style nonce="{{ csrf_token() }}">.fc-jalaliMonth-view .fc-daygrid-month-start { font-size: inherit; font-weight: inherit; }</style>
            @endif
        </x-box>
    </x-container>
@stop

{{-- FullCalendar bundles its own layout CSS via its ES modules, so
     no separate link tag is required. Any theme-specific overrides
     Snipe-IT wants to layer on top belong in overrides.less under a
     .fc scope. --}}
@section('moar_scripts')
    <script src="{{ url(mix('js/dist/snipeit-calendar.js')) }}" nonce="{{ csrf_token() }}"></script>
    <script nonce="{{ csrf_token() }}">
        document.addEventListener('DOMContentLoaded', function () {
            var config = {
                events: '{{ route('api.calendar.events') }}',
                direction: '{{ \App\Helpers\Helper::determineLanguageDirection() }}',
                locale: '{{ str_replace('_', '-', app()->getLocale()) }}-u-ca-{{ \App\Support\Jalali\Jalali::isJalaliFormat($snipeSettings->date_display_format) ? 'persian' : 'gregory' }}',
                buttonText: {
                    today: @json(trans('general.calendar_today')),
                    month: @json(trans('general.calendar_month')),
                    week: @json(trans('general.calendar_week')),
                    day: @json(trans('general.calendar_day')),
                    list: @json(trans('general.calendar_list')),
                },
                allDayText: @json(trans('general.calendar_all_day')),
                moreLinkText: @json(trans('general.calendar_more')),
                noEventsText: @json(trans('general.calendar_no_events')),
                @unless (\App\Support\Jalali\Jalali::isJalaliFormat($snipeSettings->date_display_format))
                    phpDateFormat: '{{ $snipeSettings->date_display_format }}',
                @endunless
                filter: [],
                filterMulti: true,
                onFetchMeta: function (meta) {
                    var banner = document.getElementById('calendar-truncation-banner');
                    var message = document.getElementById('calendar-truncation-banner-message');
                    if (!banner || !message) {
                        return;
                    }
                    if (meta.truncated) {
                        message.textContent = '{{ trans('general.calendar_truncation_banner') }}'
                            .replace(':returned', meta.returned)
                            .replace(':total', meta.total);
                        banner.style.display = '';
                    } else {
                        banner.style.display = 'none';
                    }
                },
                {{-- Per-button permission gates. The API already
                     filters events server-side by each source's view
                     policy, so buttons for types the viewer can't
                     access would produce zero events anyway. Hiding
                     them here also avoids leaking the app's event
                     vocabulary ("License expires", "Employment end")
                     to users whose role doesn't touch those objects. --}}
                filterButtons: [
                    @can('view', \App\Models\Asset::class)
                        {
                            name: 'maintenance.start',
                            text: '{{ trans('general.calendar_event_maintenance') }}'
                        },
                        {
                            name: 'asset.audit_due',
                            text: '{{ trans('general.calendar_event_asset_audit_due') }}'
                        },
                        {
                            name: 'asset.expected_checkin',
                            text: '{{ trans('general.calendar_event_asset_expected_checkin') }}'
                        },
                        {
                            name: 'asset.checkout',
                            text: '{{ trans('general.calendar_event_asset_checkout') }}'
                        },
                        {
                            name: 'asset.eol',
                            text: '{{ trans('general.calendar_event_asset_eol') }}'
                        },
                        {
                            name: 'asset.warranty_expiration',
                            text: '{{ trans('general.calendar_event_asset_warranty_expiration') }}'
                        },
                    @endcan
                    @can('view', \App\Models\License::class)
                        {
                            name: 'license.expiration',
                            text: '{{ trans('general.calendar_event_license_expiration') }}'
                        },
                        {
                            name: 'license.termination',
                            text: '{{ trans('general.calendar_event_license_termination') }}'
                        },
                    @endcan
                    @can('view', \App\Models\User::class)
                        {
                            name: 'user.start_date',
                            text: '{{ trans('general.calendar_event_user_start_date') }}'
                        },
                        {
                            name: 'user.end_date',
                            text: '{{ trans('general.calendar_event_user_end_date') }}'
                        },
                    @endcan
                    @can('canCheckoutAtLeastOneItemType')
                        {
                            name: 'request.reservation',
                            text: '{{ trans('general.calendar_event_request_reservation') }}'
                        },
                    @endcan
                ],
            };

            @if (\App\Support\Jalali\Jalali::isJalaliFormat($snipeSettings->date_display_format))
                {{-- FullCalendar can write Jalali dates but only knows Gregorian months, so the month
                     view here is a custom range: the whole weeks that cover one Jalali month. --}}
                var jalali = window.snipeitJalali;
                var firstDay = window.snipeit.settings.first_day_of_week;
                var dayNumber = function (date) { return Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()) / 86400000; };
                var isoDay = function (n) { return new Date(n * 86400000).toISOString().slice(0, 10); };
                var weekStart = function (n) { return n - ((n + 4 - firstDay) % 7 + 7) % 7; };
                // The grid can start up to 6 days before the month, so day 10 is always inside it.
                var monthOf = function (view) { return jalali.fromDay(dayNumber(view.currentStart) + 10); };
                var go = function (step) {
                    if (calendar.view.type !== 'jalaliMonth') {
                        return step < 0 ? calendar.prev() : calendar.next();
                    }
                    var month = monthOf(calendar.view);
                    var count = month[0] * 12 + month[1] - 1 + step;
                    calendar.gotoDate(isoDay(jalali.toDay(Math.floor(count / 12), count % 12 + 1, 1)));
                };
                var params = new URLSearchParams(window.location.search);
                var requested = params.get('view');

                config.initialView = !requested || requested === 'dayGridMonth' ? 'jalaliMonth' : requested;
                config.views = {
                    jalaliMonth: {
                        type: 'dayGrid',
                        buttonText: config.buttonText.month,
                        visibleRange: function (current) {
                            var month = jalali.fromDay(dayNumber(current));
                            var first = jalali.toDay(month[0], month[1], 1);
                            var next = month[1] === 12 ? jalali.toDay(month[0] + 1, 1, 1) : jalali.toDay(month[0], month[1] + 1, 1);
                            return { start: isoDay(weekStart(first)), end: isoDay(weekStart(next - 1) + 7) };
                        },
                        titleFormat: function (arg) {
                            var start = arg.start || arg.date;
                            var month = jalali.fromDay(Date.UTC(start.year, start.month, start.day) / 86400000 + 10);
                            var title = jalali.months[month[1] - 1] + ' ' + jalali.digits(month[0]);
                            @if (\App\Support\Jalali\Jalali::showsBoth($snipeSettings->date_display_format))
                                var first = jalali.toDay(month[0], month[1], 1);
                                title += ' (' + new Intl.DateTimeFormat('{{ str_replace('_', '-', app()->getLocale()) }}-u-ca-gregory', { month: 'short', year: 'numeric', timeZone: 'UTC' })
                                    .formatRange(first * 86400000, (first + 28) * 86400000) + ')';
                            @endif
                            return title;
                        },
                        dayHeaderFormat: { weekday: 'short' },
                        monthStartFormat: { day: 'numeric' },
                        @if (\App\Support\Jalali\Jalali::showsBoth($snipeSettings->date_display_format))
                            dayCellContent: function (arg) {
                                return { html: jalali.digits(jalali.fromDay(dayNumber(arg.date))[2]) + ' <small class="text-muted">' + arg.date.getDate() + '</small>' };
                            },
                        @endif
                        dayCellClassNames: function (arg) {
                            return jalali.fromDay(dayNumber(arg.date))[1] === monthOf(arg.view)[1] ? [] : ['fc-day-other'];
                        },
                    },
                };
                config.customButtons = {
                    jalaliPrev: { icon: config.direction === 'rtl' ? 'chevron-right' : 'chevron-left', hint: @json(trans('general.previous')), click: function () { go(-1); } },
                    jalaliNext: { icon: config.direction === 'rtl' ? 'chevron-left' : 'chevron-right', hint: @json(trans('general.next')), click: function () { go(1); } },
                };
                config.headerToolbar = {
                    left: 'jalaliPrev,jalaliNext today',
                    center: 'title',
                    right: 'jalaliMonth,timeGridWeek,timeGridDay,listWeek',
                };
                // Same address bar sync as snipeit-calendar.js, with a day that is inside the shown month.
                config.datesSet = function (arg) {
                    var state = new URLSearchParams(window.location.search);
                    var offset = arg.view.type === 'jalaliMonth' ? 10 : 0;
                    state.set('date', isoDay(dayNumber(arg.view.currentStart) + offset));
                    state.set('view', arg.view.type);
                    window.history.replaceState(null, '', window.location.pathname + '?' + state.toString() + window.location.hash);
                };
            @endif

            var calendar = window.snipeitCalendar.init('calendar', config);
        });
    </script>
@stop
