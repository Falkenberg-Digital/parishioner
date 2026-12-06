<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use App\Platform\Time\Zones;

/**
 * A tenant's languages and regional formats (ADR-0038 item 1), read from its settings: a value that
 * is missing or not understood falls back to its default, so a page always has a context. A tenant
 * that never chose its languages has every shipped one.
 */
final readonly class RegionalPreferences
{
    public const string ENABLED = 'locale.enabled';

    public const string REGION = 'locale.region';

    public const string ZONE = 'time.zone';

    public const string DATE_ORDER = 'time.date_order';

    public const string WEEK_START = 'time.week_start';

    public const array KEYS = [self::ENABLED, self::REGION, self::ZONE, self::DATE_ORDER, self::WEEK_START];

    public const array DATE_ORDERS = ['locale', 'dmy', 'mdy', 'ymd'];

    public const string DEFAULT_LANGUAGE = 'en';

    public const string DEFAULT_REGION = 'CH';

    /** @param list<string> $enabled shipped locales, English first */
    public function __construct(
        public array $enabled,
        public string $region,
        public string $timeZone,
        public string $dateOrder,
        public int $weekStart,
    ) {}

    /**
     * @param  array<string, string|null>  $settings  the tenant's values by key
     * @param  list<string>  $shipped  the shipped locales
     */
    public static function from(array $settings, array $shipped): self
    {
        $region = strtoupper($settings[self::REGION] ?? '');
        $region = preg_match('/^[A-Z]{2}$/', $region) === 1 ? $region : self::DEFAULT_REGION;
        $zone = $settings[self::ZONE] ?? '';
        $order = $settings[self::DATE_ORDER] ?? '';
        $week = $settings[self::WEEK_START] ?? '';

        return new self(
            self::enabledOf($settings[self::ENABLED] ?? implode(',', $shipped), $shipped),
            $region,
            Zones::isKnown($zone) ? $zone : self::defaultZone($region),
            in_array($order, self::DATE_ORDERS, true) ? $order : 'locale',
            preg_match('/^[1-7]$/', $week) === 1 ? (int) $week : 1,
        );
    }

    /** The zone a tenant of the region starts with (ADR-0013 item 4). */
    public static function defaultZone(string $region): string
    {
        return $region === 'CH' ? 'Europe/Zurich' : 'UTC';
    }

    /**
     * The enabled locales of a comma list: shipped ones only, in shipped order, English always.
     *
     * @param  list<string>  $shipped
     * @return list<string>
     */
    public static function enabledOf(string $list, array $shipped): array
    {
        $chosen = array_map(trim(...), explode(',', $list));

        return array_values(array_filter($shipped, static fn (string $locale): bool => $locale === self::DEFAULT_LANGUAGE || in_array($locale, $chosen, true)));
    }

    /** The formatting locale of a language in this tenant's region, such as `de-CH` (ADR-0013 item 2). */
    public function formattingLocale(string $language): string
    {
        return explode('_', $language)[0].'-'.$this->region;
    }
}
