<?php

namespace Tests\Feature\Settings;

use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\Setting;
use App\Models\User;
use App\Support\Jalali\Jalali;

beforeEach(function () {
    $this->settings->set(['date_display_format' => 'jalali Y/m/d', 'time_display_format' => 'H:i']);
});

test('dates are shown in jalali while the raw value stays gregorian', function () {
    app()->setLocale('en-US');

    expect(Helper::getFormattedDateObject('2026-12-28 14:30:00'))
        ->toBe(['datetime' => '2026-12-28 14:30:00', 'formatted' => '1405/10/07 14:30']);
    expect(Helper::getFormattedDateObject('2026-12-28', 'date'))
        ->toBe(['date' => '2026-12-28', 'formatted' => '1405/10/07']);
});

test('persian pages get persian digits month names and am pm', function () {
    app()->setLocale('fa-IR');

    expect(Jalali::display(now()->setDateTime(2026, 12, 28, 14, 30), 'jalali j F Y', 'g:iA'))->toBe('۷ دی ۱۴۰۵ ۲:۳۰ ب.ظ');
});

test('both calendars can be shown together', function () {
    $this->settings->set(['date_display_format' => 'jalali Y/m/d + Y/m/d']);

    app()->setLocale('en-US');
    expect(Helper::getFormattedDateObject('2026-12-28 14:30:00', 'datetime', false))->toBe('1405/10/07 14:30 (2026/12/28)');

    app()->setLocale('fa-IR');
    expect(Helper::getFormattedDateObject('2026-12-28', 'date', false))->toBe('۱۴۰۵/۱۰/۰۷ (2026/12/28)');

    $this->actingAs(User::factory()->superuser()->create(['locale' => 'en-US']));
    $this->get(route('calendar.index'))->assertOk()->assertSee('formatRange', false);
    $this->settings->set(['date_display_format' => 'jalali Y/m/d']);
    $this->get(route('calendar.index'))->assertOk()->assertDontSee('formatRange', false);
});

test('gregorian formats are unchanged', function () {
    app()->setLocale('fa-IR');
    $this->settings->set(['date_display_format' => 'D M d, Y']);

    expect(Helper::getFormattedDateObject('2026-12-28', 'date', false))->toBe('Mon Dec 28, 2026');
});

test('typed jalali dates become gregorian', function (string $input, string $expected) {
    expect(Jalali::toGregorianInput($input))->toBe($expected);
})->with([
    'persian digits' => ['۱۴۰۵/۱۰/۰۷', '2026-12-28'],
    'with time' => ['1405-10-07 14:30', '2026-12-28 14:30'],
    'both calendars' => ['1405/10/07 14:30 (2026/12/28)', '2026-12-28 14:30'],
    'leap day' => ['1403/12/30', '2025-03-20'],
    'gregorian stays' => ['2026-12-28', '2026-12-28'],
    'text stays' => ['next week', 'next week'],
]);

test('a jalali day that does not exist is refused', function () {
    Jalali::toGregorianInput('1404/12/30');
})->throws(\InvalidArgumentException::class);

test('the jalali picker loads only when the site uses jalali', function () {
    $user = User::factory()->superuser()->create();
    $asset = Asset::factory()->create();

    $this->actingAs($user)->get(route('hardware.edit', $asset))->assertOk()->assertSee('snipeitJalali', false);
    $this->actingAs($user)->get(route('calendar.index'))->assertOk()->assertSee('jalaliMonth', false)->assertSee('-u-ca-persian', false);

    $this->settings->set(['date_display_format' => 'Y-m-d']);
    $this->actingAs($user)->get(route('hardware.edit', $asset))->assertOk()->assertDontSee('snipeitJalali', false);
    $this->actingAs($user)->get(route('calendar.index'))->assertOk()->assertDontSee('jalaliMonth', false)->assertSee('-u-ca-gregory', false);
});

test('a superuser can choose a jalali format', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.localization.index'))->assertOk()->assertSee('value="jalali j F Y"', false);

    $this->post(route('settings.localization.save'), [
        'default_currency' => 'IRR', 'locale' => 'fa-IR', 'date_display_format' => 'jalali j F Y', 'time_display_format' => 'H:i',
    ])->assertSessionHasNoErrors();

    expect(Setting::first()->date_display_format)->toBe('jalali j F Y');
});
