<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Lists\Application\AttributeValues;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;

/**
 * A compiler of list definitions for tests without a database: the tenant is in Europe/Zurich, it is
 * 31 December 2026, 10:00 UTC, person 21 holds account 5 and person 22 account 6.
 */
trait ListCompiling
{
    /** @param list<array{string, string, ?int}> $holidays kind, local day and parish of each calendar day entry */
    protected function compiler(array $holidays = [], string $now = '2026-12-31 10:00:00'): DefinitionCompiler
    {
        // A tenant without rooms and without people, so that a full text is looked for in the texts alone.
        return new DefinitionCompiler($this->localTime($now), self::calendarDays($holidays), self::accountsOfTwo(), new FullTextCondition(self::createStub(ResourceCatalog::class), self::createStub(People::class)));
    }

    /**
     * The values of attributes over a booking search, with the same accounts and calendar days.
     *
     * @param  list<array{string, string, ?int}>  $holidays
     */
    protected function values(BookingSearch $search, array $holidays = []): AttributeValues
    {
        return new AttributeValues($search, self::accountsOfTwo(), self::calendarDays($holidays));
    }

    /** @param list<array{string, string, ?int}> $holidays */
    private static function calendarDays(array $holidays): CalendarDays
    {
        $entries = [];
        foreach ($holidays as $position => [$kind, $day, $parish]) {
            $entries[] = new CalendarDay($position + 1, CalendarDayKind::from($kind), $day, 'Holiday', null, $parish);
        }
        $days = self::createStub(CalendarDays::class);
        $days->method('all')->willReturn($entries);

        return $days;
    }

    private static function accountsOfTwo(): Accounts
    {
        $accounts = self::createStub(Accounts::class);
        $accounts->method('all')->willReturn([
            new AccountSummary(5, 21, 'anna', AccountStatus::cases()[0], false),
            new AccountSummary(6, 22, 'beat', AccountStatus::cases()[0], false),
        ]);

        return $accounts;
    }

    protected function localTime(string $now = '2026-12-31 10:00:00'): LocalTime
    {
        $regional = new class implements Regional
        {
            public function current(): RegionalPreferences
            {
                return new RegionalPreferences(['en'], 'CH', 'Europe/Zurich', 'dmy', 1);
            }
        };

        return new LocalTime($regional, new FrozenClock(new DateTimeImmutable("{$now} UTC")));
    }
}
