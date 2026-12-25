<?php

namespace Tests\Unit;

use App\Enums\ActionType;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActionTypeTranslationTest extends TestCase
{
    /**
     * The history shows trans('general.<action type>'), so a missing text appears there as a raw key.
     */
    #[DataProvider('locales')]
    public function test_every_action_type_has_a_name_in_the_history(string $locale): void
    {
        foreach (ActionType::cases() as $type) {
            $key = 'general.'.str_replace(' ', '_', $type->value);
            $this->assertTrue(Lang::hasForLocale($key, $locale), "$key is missing in $locale");
        }
    }

    public static function locales(): array
    {
        return [['en-US'], ['fa-IR']];
    }
}
