<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Domain\SessionLimits;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(SessionLimits::class)]
#[Requirement('NFR-SEC-003')]
#[Requirement('FR-USR-006')]
final class SessionLimitsTest extends TestCase
{
    public function test_the_defaults_are_twelve_hours_idle_and_thirty_days_in_all(): void
    {
        $limits = SessionLimits::defaults();

        self::assertSame([720, 43200], [$limits->idleMinutes, $limits->absoluteMinutes]);
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function sessions(): iterable
    {
        // [seconds since the last request, seconds since the session started, still valid]
        yield 'fresh' => [0, 0, true];
        yield 'idle exactly the idle period' => [3600, 3600, true];
        yield 'idle one second longer' => [3601, 3601, false];
        yield 'active but exactly at the lifetime' => [10, 86400, true];
        yield 'active but one second past the lifetime' => [10, 86401, false];
    }

    #[DataProvider('sessions')]
    public function test_a_session_is_valid_until_it_was_idle_too_long_or_has_lived_too_long(int $idle, int $age, bool $valid): void
    {
        $limits = new SessionLimits(60, 1440);
        $now = 1_800_000_000;

        self::assertSame($valid, $limits->allows($now - $age, $now - $idle, $now));
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function bounds(): iterable
    {
        yield 'shortest' => [15, 1440, true];
        yield 'idle too short' => [14, 1440, false];
        yield 'longest idle' => [10080, 129600, true];
        yield 'idle too long' => [10081, 129600, false];
        yield 'lifetime too short' => [15, 1439, false];
        yield 'lifetime too long' => [15, 129601, false];
    }

    #[DataProvider('bounds')]
    public function test_the_idle_period_lies_between_15_minutes_and_7_days_and_the_lifetime_between_1_and_90_days(int $idle, int $absolute, bool $accepted): void
    {
        if (! $accepted) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('Session limits');
        }

        $limits = new SessionLimits($idle, $absolute);

        self::assertSame([$idle, $absolute], [$limits->idleMinutes, $limits->absoluteMinutes]);
    }

    #[Requirement('NFR-A11Y-014')]
    public function test_the_deadlines_follow_the_last_request_and_the_start(): void
    {
        $limits = new SessionLimits(30, 1_440);

        self::assertSame(1_000 + 1_800, $limits->idleEndsAt(1_000));
        self::assertSame(1_000 + 86_400, $limits->lifetimeEndsAt(1_000));
        self::assertTrue($limits->allows(0, 1_000, 2_800));
        self::assertFalse($limits->allows(0, 1_000, 2_801));
    }
}
