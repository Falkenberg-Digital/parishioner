<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Domain\SignInThrottle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(SignInThrottle::class)]
#[Requirement('NFR-SEC-034')]
final class SignInThrottleTest extends TestCase
{
    /** @return iterable<string, array{int, int}> */
    public static function delays(): iterable
    {
        yield 'no failure' => [0, 0];
        yield 'five failures' => [5, 0];
        yield 'six failures' => [6, 2];
        yield 'seven failures' => [7, 4];
        yield 'ten failures' => [10, 32];
        yield 'fourteen failures' => [14, 512];
        yield 'fifteen failures reach the cap' => [15, 900];
        yield 'many failures stay at the cap' => [400, 900];
    }

    #[DataProvider('delays')]
    public function test_the_delay_doubles_from_the_sixth_failure_up_to_fifteen_minutes(int $failures, int $seconds): void
    {
        self::assertSame($seconds, SignInThrottle::delay($failures));
    }

    public function test_an_attempt_waits_until_the_delay_after_the_last_failure_has_passed(): void
    {
        self::assertSame(0, SignInThrottle::wait(5, 1000, 1000));
        self::assertSame(2, SignInThrottle::wait(6, 1000, 1000));
        self::assertSame(1, SignInThrottle::wait(6, 1000, 1001));
        self::assertSame(0, SignInThrottle::wait(6, 1000, 1002));
        self::assertSame(0, SignInThrottle::wait(6, 1000, 5000));
    }

    public function test_failures_are_counted_over_fifteen_minutes(): void
    {
        self::assertSame(900, SignInThrottle::WINDOW);
    }
}
