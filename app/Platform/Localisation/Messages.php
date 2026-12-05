<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use Illuminate\Support\Facades\File;

/**
 * The interface catalogue of one locale for the frontend: the flat JSON catalogue (lang/<locale>.json).
 * Swiss German uses the generated de_CH catalogue (ADR-0013).
 */
final class Messages
{
    /** @return array<string, string> */
    public static function forLocale(string $locale): array
    {
        $file = lang_path(self::catalogueFor($locale).'.json');
        if (! is_file($file)) {
            return [];
        }

        /** @var array<string, string> $messages */
        $messages = json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);

        return $messages;
    }

    public static function catalogueFor(string $locale): string
    {
        $region = config('locales.default_region');
        $region = is_string($region) ? $region : '';
        $regional = $locale.'_'.$region;

        return array_key_exists($regional, (array) config('locales.regional')) ? $regional : $locale;
    }
}
