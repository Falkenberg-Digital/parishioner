<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Localisation;

use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\Zones;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(RegionalPreferences::class)]
#[UsesClass(Zones::class)]
#[Requirement('NFR-I18N-002')]
#[Requirement('NFR-I18N-003')]
#[Requirement('NFR-I18N-006')]
#[Requirement('NFR-I18N-014')]
final class RegionalPreferencesTest extends TestCase
{
    private const array SHIPPED = ['en', 'de', 'fr', 'it'];

    public function test_a_tenant_without_settings_gets_the_defaults(): void
    {
        $preferences = RegionalPreferences::from([], self::SHIPPED);

        self::assertSame(self::SHIPPED, $preferences->enabled);
        self::assertSame('CH', $preferences->region);
        self::assertSame('Europe/Zurich', $preferences->timeZone);
        self::assertSame('locale', $preferences->dateOrder);
        self::assertSame(1, $preferences->weekStart);
    }

    public function test_it_reads_the_settings(): void
    {
        $preferences = RegionalPreferences::from([
            RegionalPreferences::ENABLED => 'it,de',
            RegionalPreferences::REGION => 'li',
            RegionalPreferences::ZONE => 'Europe/Vaduz',
            RegionalPreferences::DATE_ORDER => 'ymd',
            RegionalPreferences::WEEK_START => '7',
        ], self::SHIPPED);

        self::assertSame(['en', 'de', 'it'], $preferences->enabled);
        self::assertSame('LI', $preferences->region);
        self::assertSame('Europe/Vaduz', $preferences->timeZone);
        self::assertSame('ymd', $preferences->dateOrder);
        self::assertSame(7, $preferences->weekStart);
    }

    public function test_a_tenant_that_turned_every_language_off_keeps_english(): void
    {
        self::assertSame(['en'], RegionalPreferences::from([RegionalPreferences::ENABLED => ''], self::SHIPPED)->enabled);
    }

    /** @return iterable<string, array{array<string, string|null>, string, string, string, int}> */
    public static function notUnderstood(): iterable
    {
        yield 'region of three letters' => [[RegionalPreferences::REGION => 'CHE'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'region with a digit' => [[RegionalPreferences::REGION => 'C1'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'another region starts in UTC' => [[RegionalPreferences::REGION => 'DE'], 'DE', 'UTC', 'locale', 1];
        yield 'unknown zone' => [[RegionalPreferences::ZONE => 'Europe/Atlantis'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'unknown date order' => [[RegionalPreferences::DATE_ORDER => 'dym'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'week start zero' => [[RegionalPreferences::WEEK_START => '0'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'week start eight' => [[RegionalPreferences::WEEK_START => '8'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'week start seventeen' => [[RegionalPreferences::WEEK_START => '17'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'week start with text' => [[RegionalPreferences::WEEK_START => '3x'], 'CH', 'Europe/Zurich', 'locale', 1];
        yield 'week start three' => [[RegionalPreferences::WEEK_START => '3'], 'CH', 'Europe/Zurich', 'locale', 3];
        yield 'null values' => [[RegionalPreferences::REGION => null, RegionalPreferences::ZONE => null], 'CH', 'Europe/Zurich', 'locale', 1];
    }

    /** @param array<string, string|null> $settings */
    #[DataProvider('notUnderstood')]
    public function test_a_value_not_understood_falls_back_to_its_default(array $settings, string $region, string $zone, string $order, int $week): void
    {
        $preferences = RegionalPreferences::from($settings, self::SHIPPED);

        self::assertSame([$region, $zone, $order, $week], [$preferences->region, $preferences->timeZone, $preferences->dateOrder, $preferences->weekStart]);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function lists(): iterable
    {
        yield 'empty' => ['', ['en']];
        yield 'English is always enabled' => ['de', ['en', 'de']];
        yield 'shipped order and spaces' => [' it , fr,de ', ['en', 'de', 'fr', 'it']];
        yield 'unknown locales are dropped' => ['es,de,EN', ['en', 'de']];
        yield 'the pseudo-locale is never enabled' => ['en_XA', ['en']];
    }

    /** @param list<string> $expected */
    #[DataProvider('lists')]
    public function test_the_enabled_locales_are_shipped_ones_with_english(string $list, array $expected): void
    {
        self::assertSame($expected, RegionalPreferences::enabledOf($list, self::SHIPPED));
    }

    public function test_the_formatting_locale_joins_language_and_region(): void
    {
        $preferences = RegionalPreferences::from([RegionalPreferences::REGION => 'IT'], self::SHIPPED);

        self::assertSame('de-IT', $preferences->formattingLocale('de'));
        self::assertSame('en-IT', $preferences->formattingLocale('en_XA'));
    }

    public function test_the_default_zone_depends_on_the_region(): void
    {
        self::assertSame('Europe/Zurich', RegionalPreferences::defaultZone('CH'));
        self::assertSame('UTC', RegionalPreferences::defaultZone('FR'));
    }
}
