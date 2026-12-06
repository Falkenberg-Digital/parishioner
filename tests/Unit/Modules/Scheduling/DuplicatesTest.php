<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\Duplicates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(Duplicates::class)]
#[Requirement('FR-EVT-030')]
final class DuplicatesTest extends TestCase
{
    /** @return iterable<string, array{string, list<int>, list<int>}> */
    public static function drafts(): iterable
    {
        yield 'the same title and a shared parish' => ['Adventskonzert', [1], [10, 12]];
        yield 'another case and stray spaces' => ["  adventsKONZERT \t", [1, 3], [10, 12]];
        yield 'inner spaces as one' => ['Advents  konzert', [2], [13]];
        yield 'another parish' => ['Adventskonzert', [3], []];
        yield 'no parish' => ['Adventskonzert', [], []];
        yield 'another title' => ['Adventskonzert 2', [1], []];
        yield 'a title that only begins the same' => ['Advent', [1], []];
    }

    /**
     * @param  list<int>  $parishes
     * @param  list<int>  $resembling
     */
    #[DataProvider('drafts')]
    public function test_bookings_resemble_by_title_and_a_shared_parish(string $title, array $parishes, array $resembling): void
    {
        $candidates = [
            ['id' => 10, 'title' => 'Adventskonzert', 'parishes' => [1]],
            ['id' => 11, 'title' => 'Adventskonzert', 'parishes' => [2]],
            ['id' => 12, 'title' => 'ADVENTSKONZERT ', 'parishes' => [1, 2]],
            ['id' => 13, 'title' => 'Advents konzert', 'parishes' => [2]],
            ['id' => 14, 'title' => 'Probe', 'parishes' => [1]],
        ];

        self::assertSame($resembling, Duplicates::resembling($title, $parishes, $candidates));
    }

    public function test_umlauts_are_compared_without_regard_to_case(): void
    {
        self::assertSame('ökumenische feier', Duplicates::title(' ÖKUMENISCHE  Feier'));
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function kinds(): iterable
    {
        yield 'a confirmed event' => ['event', 'confirmed', true];
        yield 'a planned event' => ['event', 'planned', true];
        yield 'a cancelled event' => ['event', 'cancelled', false];
        yield 'a rental' => ['rental', null, true];
        yield 'a cancelled rental' => ['rental', 'cancelled', false];
        yield 'a blocked period' => ['blocked_period', null, false];
    }

    #[DataProvider('kinds')]
    public function test_events_and_rentals_that_are_not_cancelled_are_compared(string $kind, ?string $status, bool $compared): void
    {
        self::assertSame($compared, Duplicates::compared($kind, $status));
    }

    public function test_a_warning_is_confirmed_by_the_key_of_each_resembling_booking(): void
    {
        self::assertSame('duplicate:7', Duplicates::key(7));
        self::assertSame([7, 9], Duplicates::unconfirmed([7, 9], []));
        self::assertSame([9], Duplicates::unconfirmed([7, 9], ['duplicate:7', 'soft:room:1:9']));
        self::assertSame([], Duplicates::unconfirmed([7, 9], ['duplicate:9', 'duplicate:7']));
        self::assertSame([], Duplicates::unconfirmed([], ['duplicate:7']));
    }
}
