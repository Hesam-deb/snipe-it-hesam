<?php

namespace Tests\Unit;

use App\Console\Commands\BuildRtlStylesheets;
use App\Support\Css\RtlStylesheet;

test('css is mirrored', function (string $ltr, string $rtl) {
    expect(RtlStylesheet::mirror($ltr))->toBe($rtl);
})->with([
    'property names' => ['.a{left:0;margin-left:5px;border-top-left-radius:3px}', '.a{right:0;margin-right:5px;border-top-right-radius:3px}'],
    'keywords' => ['.a{float:left!important;text-align:right}', '.a{float:right!important;text-align:left}'],
    'four sides' => ['.a{padding:1px 2px 3px calc(4px + 1px)}', '.a{padding:1px calc(4px + 1px) 3px 2px}'],
    'corners' => ['.a{border-radius:4px 0 0 4px}', '.a{border-radius:0 4px 4px 0}'],
    'shadow' => ['.a{box-shadow:inset 3px 0 0 red,0 1px 2px #000}', '.a{box-shadow:inset -3px 0 0 red,0 1px 2px #000}'],
    'translate' => ['@media (max-width:767px){.a{transform:translate(-230px,0)}}', '@media (max-width:767px){.a{transform:translate(230px,0)}}'],
    'data urls survive' => ['.a{background:url("data:image/png;base64,left") left}', '.a{background:url("data:image/png;base64,left") right}'],
    'rtl rules stay' => ['.a[dir=rtl] .b{float:left}', '.a[dir=rtl] .b{float:left}'],
    'variables stay' => ['.a{--left:left}', '.a{--left:left}'],
]);

test('the shipped rtl stylesheets match the current css', function () {
    foreach (BuildRtlStylesheets::FILES as $source => $target) {
        expect(BuildRtlStylesheets::build($source) === file_get_contents(public_path($target)))
            ->toBeTrue("public{$target} is out of date: run php artisan snipeit:rtl-css");
    }
});
