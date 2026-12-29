<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

test('persian texts keep every placeholder and plural form of the english text', function () {
    $tokens = function (string $text): array {
        // Words like ":name", and the _START_ style ones used by the tables.
        preg_match_all('/(?<![\w:]):[a-z_]+|_[A-Z]+_/i', strip_tags($text), $found);
        $found = array_unique($found[0]);
        sort($found);

        return $found;
    };

    $problems = [];
    foreach (File::allFiles(resource_path('lang-custom/fa-IR')) as $file) {
        $group = str_replace(['\\', '.php'], ['/', ''], $file->getRelativePathname());
        $english = Arr::dot(trans($group, [], 'en-US'));

        foreach (Arr::dot(require $file->getPathname()) as $key => $persian) {
            $source = $english[$key] ?? null;
            if (! is_string($source)) {
                $problems[] = "{$group}.{$key} does not exist in English";
            } elseif ($tokens($source) !== $tokens($persian) || substr_count($source, '|') !== substr_count($persian, '|')) {
                $problems[] = "{$group}.{$key}: {$persian}";
            }
        }
    }

    expect($problems)->toBe([]);
});

test('persian texts do not break the scripts they are printed into', function () {
    $broken = [];
    foreach (File::allFiles(resource_path('lang/en-US')) as $file) {
        $group = str_replace(['\\', '.php'], ['/', ''], $file->getRelativePathname());
        $persian = Arr::dot((array) trans($group, [], 'fa-IR'));

        foreach (Arr::dot((array) trans($group, [], 'en-US')) as $key => $english) {
            // A line break inside a quoted JavaScript string stops the whole script.
            if (is_string($english) && ! str_contains(trim($english), "\n") && str_contains((string) ($persian[$key] ?? ''), "\n")) {
                $broken[] = "{$group}.{$key}";
            }
        }
    }

    expect($broken)->toBe([]);
});

test('the corrected persian wins over the text that ships with snipe it', function () {
    expect(trans('general.checkout', [], 'fa-IR'))->toBe('تحویل');
    expect(trans('general.checkin', [], 'fa-IR'))->toBe('عودت');
});
