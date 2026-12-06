<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\Conflicts;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** What stands between a booking and its resources (ADR-0054, ADR-0055). */
#[CoversClass(Conflicts::class)]
final class ConflictsTest extends TestCase
{
    private const string ZONE = 'Europe/Zurich';

    /**
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return array{id: int, holds: bool, from: DateTimeImmutable, until: DateTimeImmutable, rooms: list<int>, equipment: list<int>}
     */
    private static function span(int $id, bool $holds, string $from, string $until, array $rooms = [1], array $equipment = []): array
    {
        return ['id' => $id, 'holds' => $holds, 'from' => new DateTimeImmutable($from), 'until' => new DateTimeImmutable($until), 'rooms' => $rooms, 'equipment' => $equipment];
    }

    /** @return array{type: string, resource: string, id: int, booking: int, coupling: ?int} */
    private static function obstacle(string $type, int $booking, int $id = 1, string $resource = 'room', ?int $coupling = null): array
    {
        return ['type' => $type, 'resource' => $resource, 'id' => $id, 'booking' => $booking, 'coupling' => $coupling];
    }

    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-016')]
    #[Requirement('FR-BKG-017')]
    public function test_an_overlap_is_hard_when_both_hold_and_soft_when_a_planned_event_is_involved(): void
    {
        $draft = self::span(0, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [1, 2], [7]);
        $others = [
            self::span(5, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [1], [7]),
            self::span(6, false, '2026-12-20 15:00Z', '2026-12-20 16:30Z', [2]),
            self::span(8, true, '2026-12-20 18:00Z', '2026-12-20 19:00Z', [2]),
            self::span(9, true, '2026-12-20 10:00Z', '2026-12-20 12:00Z', [3]),
        ];

        self::assertSame([
            self::obstacle(Conflicts::TAKEN, 5),
            self::obstacle(Conflicts::SOFT, 6, 2),
            self::obstacle(Conflicts::TAKEN, 5, 7, 'equipment'),
        ], Conflicts::of($draft, $others, [], [], self::ZONE));

        $planned = ['holds' => false] + $draft;
        self::assertSame([
            self::obstacle(Conflicts::SOFT, 5),
            self::obstacle(Conflicts::SOFT, 6, 2),
            self::obstacle(Conflicts::SOFT, 5, 7, 'equipment'),
        ], Conflicts::of($planned, $others, [], [], self::ZONE));
    }

    #[Requirement('FR-BKG-013')]
    public function test_the_booking_itself_is_left_out(): void
    {
        $draft = self::span(5, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z');

        self::assertSame([], Conflicts::of($draft, [$draft], [1 => [3, 3]], [], self::ZONE));
        self::assertSame(
            [self::obstacle(Conflicts::TAKEN, 6)],
            Conflicts::of($draft, [$draft, self::span(6, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z')], [], [], self::ZONE),
            'The bookings after it still count.',
        );
    }

    #[Requirement('FR-BKG-008')]
    #[Requirement('FR-ADM-014')]
    public function test_a_coupling_blocks_both_ways_but_not_a_room_the_draft_names_itself(): void
    {
        $couplings = [[11, 1, 2], [12, 3, 2]];
        $inTwo = self::span(5, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [2]);
        $plannedInThree = self::span(6, false, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [3]);

        self::assertSame([self::obstacle(Conflicts::COUPLED, 5, 1, 'room', 11)], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [1]), [$inTwo], [], $couplings, self::ZONE));
        self::assertSame([self::obstacle(Conflicts::COUPLED, 9, 2, 'room', 12)], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [2]), [self::span(9, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [3])], [], $couplings, self::ZONE));
        self::assertSame([self::obstacle(Conflicts::SOFT, 6, 2, 'room', 12)], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [2]), [$plannedInThree], [], $couplings, self::ZONE));
        self::assertSame([], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [1]), [$plannedInThree], [], $couplings, self::ZONE), 'Two rooms coupled to the same room do not block each other.');
        self::assertSame([self::obstacle(Conflicts::TAKEN, 5, 2)], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z', [1, 2]), [$inTwo], [], $couplings, self::ZONE));
        self::assertSame([], Conflicts::of(self::span(0, true, '2026-12-20 18:00Z', '2026-12-20 19:00Z', [1]), [$inTwo], [], $couplings, self::ZONE), 'Back to back through a coupling is free.');
    }

    /** @return iterable<string, array{array{int, int}, string, string, bool}> */
    public static function turnarounds(): iterable
    {
        // The other booking runs 20 December 16:00 to 18:00 UTC.
        yield 'just inside the days after' => [[0, 2], '2026-12-22 17:59Z', '2026-12-22 20:00Z', true];
        yield 'on the boundary after' => [[0, 2], '2026-12-22 18:00Z', '2026-12-22 20:00Z', false];
        yield 'right after' => [[0, 2], '2026-12-20 18:00Z', '2026-12-20 19:00Z', true];
        yield 'just inside the day before' => [[1, 0], '2026-12-19 10:00Z', '2026-12-19 16:01Z', true];
        yield 'on the boundary before' => [[1, 0], '2026-12-19 10:00Z', '2026-12-19 16:00Z', false];
        yield 'right before' => [[1, 0], '2026-12-20 15:00Z', '2026-12-20 16:00Z', true];
        yield 'the days after of the earlier booking count as well' => [[1, 2], '2026-12-19 10:00Z', '2026-12-19 16:00Z', true];
        yield 'the days before of the later booking count as well' => [[2, 0], '2026-12-22 10:00Z', '2026-12-22 17:59Z', true];
    }

    /** @param array{int, int} $buffer */
    #[DataProvider('turnarounds')]
    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-BKG-011')]
    #[Requirement('FR-ADM-015')]
    public function test_a_booking_inside_the_buffer_days_is_a_tight_turnaround(array $buffer, string $from, string $until, bool $tight): void
    {
        $other = self::span(5, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [1], [7]);

        self::assertSame(
            $tight ? [self::obstacle(Conflicts::TIGHT, 5)] : [],
            Conflicts::of(self::span(0, true, $from, $until, [1], [7]), [$other], [1 => $buffer, 2 => [9, 9]], [], self::ZONE),
        );
    }

    #[Requirement('FR-BKG-011')]
    public function test_an_overlap_is_a_conflict_and_no_turnaround(): void
    {
        $other = self::span(5, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z');

        self::assertSame([self::obstacle(Conflicts::TAKEN, 5)], Conflicts::of(self::span(0, true, '2026-12-20 17:00Z', '2026-12-20 19:00Z'), [$other], [1 => [3, 3]], [], self::ZONE));
    }

    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-ADM-015')]
    public function test_equipment_and_rooms_without_buffer_days_have_no_turnaround(): void
    {
        $other = self::span(5, true, '2026-12-20 16:00Z', '2026-12-20 18:00Z', [1], [7]);

        self::assertSame([], Conflicts::of(self::span(0, true, '2026-12-20 18:00Z', '2026-12-20 19:00Z', [1], [7]), [$other], [], [], self::ZONE));
        self::assertSame([], Conflicts::of(self::span(0, true, '2026-12-20 18:00Z', '2026-12-20 19:00Z', [1]), [$other], [1 => [0, 0]], [], self::ZONE));
        self::assertSame([], Conflicts::of(self::span(0, true, '2026-12-20 15:00Z', '2026-12-20 16:00Z', [1]), [$other], [1 => [0, 0]], [], self::ZONE));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function switches(): iterable
    {
        // One day after an end at 10:00 local time is 10:00 local time the next day, across both switches.
        yield 'March, one minute early' => ['2026-03-28 09:00Z', '2026-03-29 07:59Z', true];
        yield 'March, on the boundary' => ['2026-03-28 09:00Z', '2026-03-29 08:00Z', false];
        yield 'October, one minute early' => ['2026-10-24 08:00Z', '2026-10-25 08:59Z', true];
        yield 'October, on the boundary' => ['2026-10-24 08:00Z', '2026-10-25 09:00Z', false];
    }

    #[DataProvider('switches')]
    #[Requirement('FR-BKG-010')]
    public function test_buffer_days_are_calendar_days_across_the_daylight_saving_switches(string $end, string $start, bool $tight): void
    {
        $earlier = new DateTimeImmutable($end);
        $later = new DateTimeImmutable($start);

        self::assertSame($tight, Conflicts::tight($earlier->modify('-1 hour'), $earlier, $later, $later->modify('+1 hour'), 0, 1, self::ZONE));
        self::assertSame($tight, Conflicts::tight($later, $later->modify('+1 hour'), $earlier->modify('-1 hour'), $earlier, 1, 0, self::ZONE), 'The days before of the later booking measure the same way.');
    }
}
