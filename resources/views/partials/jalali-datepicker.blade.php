{{--
    Jalali date picker. Loaded right after all.js when the site date format is Jalali.

    It takes over every [data-provide="datetimepicker"] field before snipeit.js does. The original
    input keeps its name and its Gregorian value and is hidden; the person sees and types a Jalali
    date next to it. It answers the few calls the app makes on the normal picker
    (date, minDate, maxDate, destroy and the dp.change event).
--}}
@php
    use App\Support\Jalali\Jalali;

    $jalaliPersian = str_starts_with(app()->getLocale(), 'fa');
    $jalaliConfig = [
        'persian' => $jalaliPersian,
        'both' => Jalali::showsBoth($snipeSettings->date_display_format),
        'months' => array_values($jalaliPersian ? Jalali::MONTHS_FA : Jalali::MONTHS),
        'days' => array_values(trans('datepicker.min_days')),
        'dayNames' => array_values(trans('datepicker.days')),
        'firstDay' => (int) $snipeSettings->week_start,
        'text' => [
            'choose' => trans('general.select_date'),
            'placeholder' => trans('general.jalali_placeholder'),
            'placeholderTime' => trans('general.jalali_placeholder_time'),
            'previous' => trans('general.jalali_previous_month'),
            'next' => trans('general.jalali_next_month'),
            'month' => trans('general.calendar_month'),
            'year' => trans('general.jalali_year'),
            'time' => trans('general.jalali_time'),
            'today' => trans('datepicker.today'),
            'clear' => trans('datepicker.clear'),
            'close' => trans('general.close'),
        ],
    ];
@endphp
<style nonce="{{ csrf_token() }}">
    .jalali-picker.dropdown-menu { display: block; width: 280px; padding: 10px; z-index: 1060; text-align: center; background-color: var(--box-bg, #fff); color: var(--color-fg, #333); }
    .jalali-picker-row { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: space-between; }
    .jalali-picker select, .jalali-picker input { height: 30px; padding: 2px 6px; border: 1px solid #999; border-radius: 3px; background: inherit; color: inherit; }
    .jalali-picker input { flex: 1 1 100%; }
    .jalali-picker.dropdown-menu input[type="time"], .jalali-picker.dropdown-menu select { color: var(--color-fg, #333); }
    .jalali-picker select option { background: Canvas; color: CanvasText; }
    .jalali-picker select { flex: 1; min-width: 0; }
    .jalali-picker table { width: 100%; margin: 8px 0; table-layout: fixed; }
    .jalali-picker th { text-align: center; font-weight: 600; padding: 4px 0; }
    .jalali-picker td { padding: 1px; }
    .jalali-picker-day { width: 100%; height: 32px; padding: 0; border: 1px solid transparent; border-radius: 3px; background: none; color: inherit; }
    .jalali-picker-day small { display: block; font-size: 10px; line-height: 1; opacity: .7; }
    .jalali-picker-day:hover, .jalali-picker-day:focus { border-color: currentColor; }
    .jalali-picker-day.is-today { font-weight: 700; text-decoration: underline; }
    .jalali-picker-day[aria-pressed="true"] { background: #205a8e; color: #fff; }
    .jalali-picker-day:disabled { opacity: .35; }
</style>
<script nonce="{{ csrf_token() }}">
(function ($) {
    var config = @json($jalaliConfig);
    var MS = 86400000;
    var rtl = document.documentElement.dir === 'rtl' || getComputedStyle(document.body).direction === 'rtl';

    // Days are counted from 1970-01-01. Same calendar rules as App\Support\Jalali\Jalali.
    function rawDay(y, m, d) {
        y += 1595;
        return 365 * y + Math.floor(y / 33) * 8 + Math.floor((y % 33 + 3) / 4) + d + (m < 7 ? (m - 1) * 31 : (m - 7) * 30 + 186);
    }
    var OFFSET = rawDay(1405, 1, 1) - Date.UTC(2026, 2, 21) / MS;
    function toDay(y, m, d) { return rawDay(y, m, d) - OFFSET; }
    function fromDay(n) {
        var y = new Date(n * MS).getUTCFullYear() - 621;
        if (toDay(y, 1, 1) > n) { y--; }
        var r = n - toDay(y, 1, 1);
        return r < 186 ? [y, 1 + Math.floor(r / 31), 1 + r % 31] : [y, 7 + Math.floor((r - 186) / 30), 1 + (r - 186) % 30];
    }
    function monthLength(y, m) { return (m === 12 ? toDay(y + 1, 1, 1) : toDay(y, m + 1, 1)) - toDay(y, m, 1); }
    function dayOf(mo) { return Date.UTC(mo.year(), mo.month(), mo.date()) / MS; }
    function momentOf(n, h, i, s) {
        var d = new Date(n * MS);
        return moment([d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate(), h || 0, i || 0, s || 0]);
    }
    function digits(v) { return config.persian ? String(v).replace(/\d/g, function (c) { return '۰۱۲۳۴۵۶۷۸۹'[c]; }) : String(v); }
    function latin(v) {
        return v.replace(/[۰-۹]/g, function (c) { return c.charCodeAt(0) - 1776; }).replace(/[٠-٩]/g, function (c) { return c.charCodeAt(0) - 1632; });
    }
    function pad(v) { return (v < 10 ? '0' : '') + v; }
    window.snipeitJalali = { toDay: toDay, fromDay: fromDay, digits: digits, months: config.months };

    function attach(wrapper) {
        var $wrapper = $(wrapper);
        var format = $wrapper.data('format') || 'YYYY-MM-DD HH:mm:ss';
        if ($wrapper.data('DateTimePicker') || format.indexOf('YYYY') === -1) { return; }
        var $input = $wrapper.find('input').first();
        if (!$input.length) { return; }
        var input = $input[0];
        var withTime = /h/i.test(format);
        var value = null, min = null, max = null, $popup = null, view = null;

        var $text = $('<input type="text" class="form-control" autocomplete="off" aria-haspopup="dialog" aria-expanded="false">')
            .attr('placeholder', withTime ? config.text.placeholderTime : config.text.placeholder)
            .attr('aria-label', $input.attr('aria-label') || null)
            .css({ direction: 'ltr', textAlign: rtl ? 'right' : 'left' })
            .prop({ required: input.required, disabled: input.disabled, readOnly: input.readOnly });
        if (input.id) {
            $text.attr('id', input.id + '_jalali');
            $('label').filter(function () { return this.htmlFor === input.id; }).attr('for', input.id + '_jalali');
        }
        input.type = 'hidden';
        $input.after($text);

        function show() {
            if (!value) { $text.val(''); return; }
            var j = fromDay(dayOf(value));
            $text.val(digits(j[0] + '/' + pad(j[1]) + '/' + pad(j[2]) + (withTime ? ' ' + pad(value.hour()) + ':' + pad(value.minute()) : ''))
                + (config.both ? ' (' + value.clone().locale('en').format('YYYY/MM/DD') + ')' : ''));
        }
        function allowed(n) { return !(min && n < dayOf(min)) && !(max && n > dayOf(max)); }
        function set(next, silent) {
            if (next && (!next.isValid() || !allowed(dayOf(next)))) { show(); return; }
            var old = value;
            value = next || null;
            input.value = value ? value.clone().locale('en').format(format) : '';
            show();
            if (silent || (old ? old.isSame(value) : !value)) { return; }
            input.dispatchEvent(new Event('change', { bubbles: true }));
            $input.trigger($.Event('dp.change', { date: value ? value.clone() : false, oldDate: old || false }));
        }
        function parse(typed) {
            var p = /^(\d{4})[\/.\-](\d{1,2})[\/.\-](\d{1,2})(?:[ T]+(\d{1,2}):(\d{2}))?$/.exec(latin(typed).replace(/\(.*\)/, '').trim());
            if (!p) { return null; }
            var y = +p[1], m = +p[2], d = +p[3];
            var clock = value || moment();
            var h = p[4] === undefined ? (withTime ? clock.hour() : 0) : +p[4];
            var i = p[5] === undefined ? (withTime ? clock.minute() : 0) : +p[5];
            if (h > 23 || i > 59) { return null; }
            if (y >= 1700) { return moment([y, m - 1, d, h, i]); } // a pasted Gregorian date
            return m >= 1 && m <= 12 && d >= 1 && d <= monthLength(y, m) ? momentOf(toDay(y, m, d), h, i) : null;
        }

        function pick(n) {
            var clock = value || moment();
            set(withTime ? momentOf(n, clock.hour(), clock.minute(), clock.second()) : momentOf(n));
        }
        function draw(focus) {
            var y = view[0], m = view[1], d, i;
            var today = dayOf(moment()), chosen = value ? dayOf(value) : null, first = toDay(y, m, 1), length = monthLength(y, m);
            // 1970-01-01 was a Thursday (4).
            var blanks = ((first + 4 - config.firstDay) % 7 + 7) % 7;
            $popup.find('[data-part=month]').val(m);
            var $year = $popup.find('[data-part=year]').empty();
            var now = fromDay(today)[0];
            for (i = Math.min(y, now - 80); i <= Math.max(y, now + 20); i++) { $year.append($('<option>').val(i).text(digits(i))); }
            $year.val(y);
            var tab = chosen !== null && chosen >= first && chosen < first + length ? chosen : (today >= first && today < first + length ? today : first);
            if (focus !== undefined) { tab = focus; }
            var $row = $('<tr>'), $body = $popup.find('tbody').empty();
            for (i = 0; i < blanks; i++) { $row.append('<td>'); }
            for (d = 1; d <= length; d++) {
                var n = first + d - 1;
                $row.append($('<td>').append($('<button type="button" class="jalali-picker-day">')
                    .text(digits(d)).append(config.both ? $('<small>').text(new Date(n * 86400000).getUTCDate()) : null).attr('data-day', n).toggleClass('is-today', n === today)
                    .attr('aria-label', config.dayNames[((n + 4) % 7 + 7) % 7] + ' ' + digits(d) + ' ' + config.months[m - 1] + ' ' + digits(y))
                    .attr('aria-pressed', String(n === chosen)).attr('tabindex', n === tab ? 0 : -1).prop('disabled', !allowed(n))));
                if ((blanks + d) % 7 === 0 || d === length) { $body.append($row); $row = $('<tr>'); }
            }
            if (withTime) { $popup.find('[data-part=time]').val((value || moment()).clone().locale('en').format('HH:mm')); }
            if (focus !== undefined) { $popup.find('[data-day="' + focus + '"]').focus(); }
        }
        function move(months) {
            var k = view[0] * 12 + view[1] - 1 + months;
            view = [Math.floor(k / 12), k % 12 + 1];
        }
        function open() {
            if ($popup || $text.prop('disabled') || $text.prop('readOnly')) { return; }
            view = fromDay(value ? dayOf(value) : dayOf(moment()));
            var t = config.text;
            var arrow = function (step) {
                return $('<button type="button" class="btn btn-default btn-sm">').attr({ 'data-step': step, 'aria-label': step < 0 ? t.previous : t.next })
                    .append($('<i aria-hidden="true">').addClass('fa-solid ' + ((step < 0) !== rtl ? 'fa-chevron-left' : 'fa-chevron-right')));
            };
            var action = function (name) { return $('<button type="button" class="btn btn-default btn-sm">').attr('data-action', name).text(t[name]); };
            var $month = $('<select data-part="month">').attr('aria-label', t.month);
            config.months.forEach(function (name, i) { $month.append($('<option>').val(i + 1).text(name)); });
            var $head = $('<tr>');
            for (var i = 0; i < 7; i++) {
                var w = (config.firstDay + i) % 7;
                $head.append($('<th scope="col">').attr('abbr', config.dayNames[w]).text(config.days[w]));
            }
            $popup = $('<div class="dropdown-menu jalali-picker" role="dialog">').attr({ 'aria-label': t.choose, dir: rtl ? 'rtl' : 'ltr' }).append(
                $('<div class="jalali-picker-row">').append(arrow(-1), $month, $('<select data-part="year">').attr('aria-label', t.year), arrow(1)),
                $('<table>').append($('<thead>').append($head), '<tbody>'),
                $('<div class="jalali-picker-row">').append(
                    withTime ? $('<input type="time" data-part="time">').attr('aria-label', t.time) : null, action('today'), action('clear'), action('close'))
            ).appendTo($wrapper);
            draw();
            $text.attr('aria-expanded', 'true');

            var box = $wrapper[0].getBoundingClientRect(), height = $popup.outerHeight();
            var above = box.bottom + height > window.innerHeight && box.top > height;
            $popup.css({ top: above ? 'auto' : '100%', bottom: above ? '100%' : 'auto', left: rtl ? 'auto' : 0, right: rtl ? 0 : 'auto' });
            var place = $popup[0].getBoundingClientRect();
            if (place.left < 0) { $popup.css({ left: 0, right: 'auto' }); }
            if (place.right > document.documentElement.clientWidth) { $popup.css({ right: 0, left: 'auto' }); }

            $popup.on('click', '[data-step]', function () { move(+$(this).data('step')); draw(); })
                .on('change', '[data-part=month], [data-part=year]', function () {
                    view = [+$popup.find('[data-part=year]').val(), +$popup.find('[data-part=month]').val()];
                    draw();
                })
                .on('change', '[data-part=time]', function () {
                    var p = this.value.split(':');
                    if (p.length > 1) { set(momentOf(value ? dayOf(value) : dayOf(moment()), +p[0], +p[1])); }
                })
                // Fields inside the popup must not look like a change of the form field.
                .on('change input', function (e) { e.stopPropagation(); })
                .on('click', '[data-day]', function () { var n = +$(this).attr('data-day'); pick(n); if (withTime) { draw(n); } else { close(true); } })
                .on('click', '[data-action]', function () {
                    var name = $(this).data('action');
                    if (name === 'today') { set(withTime ? moment() : momentOf(dayOf(moment()))); }
                    if (name === 'clear') { set(null); }
                    close(true);
                })
                .on('keydown', '[data-day]', function (e) {
                    var step = { ArrowLeft: rtl ? 1 : -1, ArrowRight: rtl ? -1 : 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
                    var n = +$(this).attr('data-day');
                    if (step) { n += step; }
                    else if (e.key === 'PageUp' || e.key === 'PageDown') {
                        move(e.key === 'PageUp' ? -1 : 1);
                        n = toDay(view[0], view[1], Math.min(fromDay(n)[2], monthLength(view[0], view[1])));
                    } else { return; }
                    e.preventDefault();
                    if (allowed(n)) { view = fromDay(n); draw(n); }
                });
            $(document).on('mousedown.jalali focusin.jalali', function (e) { if (!$wrapper[0].contains(e.target) ) { close(); } });
        }
        function close(refocus) {
            if (!$popup) { return; }
            $popup.remove();
            $popup = null;
            $(document).off('mousedown.jalali focusin.jalali');
            $text.attr('aria-expanded', 'false');
            if (refocus) { $text.focus(); }
        }

        $text.on('click.jalali', open).on('change.jalali', function (e) {
            e.stopPropagation();
            var typed = $text.val().trim();
            if (typed === '') { set(null); } else { var next = parse(typed); if (next) { set(next); } else { show(); } }
            if ($popup) { view = fromDay(dayOf(value || moment())); draw(); }
        });
        $wrapper.on('click.jalali', '.input-group-addon', function () { if ($popup) { close(); } else { open(); } })
            .on('keydown.jalali', function (e) {
                if (e.key === 'Escape' && $popup) { e.stopPropagation(); close(true); }
                if (e.key === 'ArrowDown' && e.target === $text[0]) { e.preventDefault(); open(); $popup && $popup.find('[data-day][tabindex=0]').focus(); }
            });

        function limit(v) { return v ? moment(v) : null; }
        $wrapper.data('DateTimePicker', {
            date: function (v) {
                if (!arguments.length) { return value ? value.clone() : null; }
                set(v ? moment(v) : null);
            },
            minDate: function (v) { if (!arguments.length) { return min || false; } min = limit(v); },
            maxDate: function (v) { if (!arguments.length) { return max || false; } max = limit(v); },
            show: open,
            hide: function () { close(); },
            destroy: function () {
                close();
                $wrapper.off('.jalali').removeData('DateTimePicker');
                $text.remove();
                input.type = 'text';
            }
        });

        var cap = $wrapper.data('max-date');
        var start = String(input.value || '').trim();
        if (start) {
            var parsed = moment(start, [format, 'YYYY-MM-DD HH:mm:ss', 'YYYY-MM-DD HH:mm', 'YYYY-MM-DD'], true);
            // Leave a value we cannot read visible and unchanged.
            if (parsed.isValid()) { value = parsed; show(); } else { $text.val(start); }
        } else if ($wrapper.data('default-now') !== false) {
            set(moment(), true);
        }
        if (cap) { max = cap === 'today' ? moment().endOf('day') : limit(cap); }
    }

    function attachAll(scope) {
        var $scope = scope ? $(scope) : $(document);
        $scope.find('[data-provide="datetimepicker"]').addBack('[data-provide="datetimepicker"]').each(function () { attach(this); });
    }

    attachAll();
    // snipeit.js defines this when the page is ready, and calls it for fields added later.
    $(function () {
        var original = window.snipeitInitDatetimepickers;
        window.snipeitInitDatetimepickers = function (scope) { attachAll(scope); original(scope); };
        // Livewire adds fields without calling it. The delay lets wire:model fill the value first.
        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                change.addedNodes.forEach(function (node) { if (node.nodeType === 1) { setTimeout(function () { attachAll(node); }, 0); } });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
})(jQuery);
</script>
