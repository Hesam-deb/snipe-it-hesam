<?php

namespace App\Support\Css;

/**
 * Mirrors a compiled left-to-right stylesheet for right-to-left languages.
 *
 * shortcut: covers the CSS that Snipe-IT ships, not all of CSS; use the rtlcss npm package if that stops being enough.
 */
class RtlStylesheet
{
    /**
     * Rules that must stay as they are: already written for one direction, or positioned from the left by JavaScript.
     */
    private const KEEP = '/dir=["\']?(rtl|ltr)|direction-(rtl|ltr)|\.colorpicker|(^|,)\.popover($|,)/';

    public static function mirror(string $css): string
    {
        return preg_replace_callback('/([^{}]*)\{([^{}]*)\}/', function (array $rule): string {
            if (preg_match(self::KEEP, trim($rule[1]))) {
                return $rule[0];
            }

            return $rule[1].'{'.implode(';', array_map(self::declaration(...), self::split($rule[2], ';'))).'}';
        }, $css);
    }

    private static function declaration(string $declaration): string
    {
        if (! preg_match('/^(\s*)([a-z-]+)(\s*:\s*)(.*?)(\s*!important)?(\s*)$/is', $declaration, $part) || str_starts_with($part[2], '--')) {
            return $declaration;
        }

        $property = strtolower($part[2]);
        $value = $part[4];

        $value = match (true) {
            in_array($property, ['float', 'clear', 'text-align', 'transform-origin', '-webkit-transform-origin', '-ms-transform-origin'], true) => self::swapSides($value),
            in_array($property, ['margin', 'padding', 'inset', 'border-width', 'border-color', 'border-style'], true) => self::mirrorBox($value),
            str_ends_with($property, 'border-radius') => implode('/', array_map(self::mirrorCorners(...), self::split($value, '/'))),
            str_ends_with($property, 'box-shadow') || $property === 'text-shadow' => implode(',', array_map(self::mirrorShadow(...), self::split($value, ','))),
            str_ends_with($property, 'transform') => self::mirrorTranslate($value),
            in_array($property, ['background', 'background-image', 'background-position'], true) => self::mirrorBackground($value),
            default => $value,
        };

        return $part[1].self::swapSides($part[2]).$part[3].$value.($part[5] ?? '').($part[6] ?? '');
    }

    private static function swapSides(string $text): string
    {
        return preg_replace_callback('/\b(left|right)\b/i', fn (array $side): string => strtolower($side[1]) === 'left' ? 'right' : 'left', $text);
    }

    private static function mirrorBox(string $value): string
    {
        $sides = self::split(trim($value), ' ');

        return count($sides) === 4 ? "{$sides[0]} {$sides[3]} {$sides[2]} {$sides[1]}" : $value;
    }

    private static function mirrorCorners(string $value): string
    {
        $corners = self::split(trim($value), ' ');

        return match (count($corners)) {
            2 => "{$corners[1]} {$corners[0]}",
            3 => "{$corners[1]} {$corners[0]} {$corners[1]} {$corners[2]}",
            4 => "{$corners[1]} {$corners[0]} {$corners[3]} {$corners[2]}",
            default => $value,
        };
    }

    private static function mirrorShadow(string $shadow): string
    {
        return preg_replace_callback('/^((?:\s*(?:inset|#[0-9a-f]+|[a-z]+\([^)]*\)))*\s*)(-?[\d.]+[a-z]*)(?=\s)/i', fn (array $part): string => $part[1].self::negate($part[2]), $shadow);
    }

    private static function mirrorTranslate(string $value): string
    {
        return preg_replace_callback('/(translate(?:X|3d)?\(\s*)(-?[\d.]+[a-z%]*)(?=\s*[,)])/i', fn (array $part): string => $part[1].self::negate($part[2]), $value);
    }

    private static function mirrorBackground(string $value): string
    {
        // Leave url(...) alone: a file name may contain "left" or "right".
        return implode('', array_map(
            fn (string $piece): string => preg_match('/^url\(/i', $piece) ? $piece : self::swapSides($piece),
            preg_split('/(url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\))/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE)
        ));
    }

    private static function negate(string $length): string
    {
        if ((float) $length === 0.0) {
            return $length;
        }

        return str_starts_with($length, '-') ? substr($length, 1) : '-'.$length;
    }

    /**
     * Split on a separator that is not inside quotes or brackets.
     *
     * @return array<int, string>
     */
    private static function split(string $text, string $separator): array
    {
        $pattern = '/(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|(\((?:[^()"\']++|"[^"]*"|\'[^\']*\'|(?1))*\))|[^'.preg_quote($separator, '/').'])+/s';
        preg_match_all($pattern, $text, $parts);

        return $parts[0];
    }
}
