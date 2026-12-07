<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\LocalTime;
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
        $entries = [];
        foreach ($holidays as $position => [$kind, $day, $parish]) {
            $entries[] = new CalendarDay($position + 1, CalendarDayKind::from($kind), $day, 'Holiday', null, $parish);
        }
        $days = self::createStub(CalendarDays::class);
        $days->method('all')->willReturn($entries);
        $accounts = self::createStub(Accounts::class);
        $accounts->method('all')->willReturn([
            new AccountSummary(5, 21, 'anna', AccountStatus::cases()[0], false),
            new AccountSummary(6, 22, 'beat', AccountStatus::cases()[0], false),
        ]);

        return new DefinitionCompiler($this->localTime($now), $days, $accounts);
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
