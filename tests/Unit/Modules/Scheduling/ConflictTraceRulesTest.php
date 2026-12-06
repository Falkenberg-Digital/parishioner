<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\ConflictRecord;
use App\Modules\Scheduling\Contracts\ConflictResolution;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Domain\ConflictTraceRules;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(ConflictTraceRules::class)]
#[CoversClass(ConflictRecord::class)]
#[Requirement('FR-BKG-035')]
final class ConflictTraceRulesTest extends TestCase
{
    public function test_both_bookings_name_a_conflict_alike(): void
    {
        $fromLower = ConflictTraceRules::pair('soft', 'room', 4, 7, 9);
        $fromHigher = ConflictTraceRules::pair('soft', 'room', 9, 7, 4);

        self::assertSame(['type' => 'soft', 'kind' => 'room', 'booking' => 4, 'other' => 9, 'resource' => 7, 'otherResource' => 7], $fromLower);
        self::assertSame($fromLower, $fromHigher);
        self::assertSame('soft:room:4:9:7:7', ConflictTraceRules::key($fromLower));
    }

    public function test_a_coupling_gives_each_booking_its_own_room(): void
    {
        $couplings = [[3, 7, 8], [5, 7, 2]];
        self::assertSame(8, ConflictTraceRules::partner(3, 7, $couplings));
        self::assertSame(7, ConflictTraceRules::partner(3, 8, $couplings));
        self::assertSame(2, ConflictTraceRules::partner(5, 7, $couplings));
        self::assertNull(ConflictTraceRules::partner(null, 7, $couplings));
        self::assertNull(ConflictTraceRules::partner(6, 7, $couplings));

        $fromLower = ConflictTraceRules::pair('soft', 'room', 4, 7, 9, 8);
        $fromHigher = ConflictTraceRules::pair('soft', 'room', 9, 8, 4, 7);
        self::assertSame(['type' => 'soft', 'kind' => 'room', 'booking' => 4, 'other' => 9, 'resource' => 7, 'otherResource' => 8], $fromLower);
        self::assertSame($fromLower, $fromHigher);
        self::assertSame('soft:room:4:9:7:8', ConflictTraceRules::key($fromLower));
    }

    /** @return iterable<string, array{string, string, string, string, string, string}> */
    public static function spans(): iterable
    {
        yield 'an overlap in the middle' => ['10:00', '12:00', '11:00', '13:00', '11:00', '12:00'];
        yield 'the same overlap from the other booking' => ['11:00', '13:00', '10:00', '12:00', '11:00', '12:00'];
        yield 'one booking inside the other' => ['10:00', '16:00', '11:00', '12:00', '11:00', '12:00'];
        yield 'the time between two bookings' => ['10:00', '12:00', '14:00', '15:00', '12:00', '14:00'];
        yield 'the time between them from the later booking' => ['14:00', '15:00', '10:00', '12:00', '12:00', '14:00'];
        yield 'bookings that touch' => ['10:00', '12:00', '12:00', '13:00', '12:00', '12:00'];
        yield 'bookings that touch, from the later one' => ['12:00', '13:00', '10:00', '12:00', '12:00', '12:00'];
    }

    #[DataProvider('spans')]
    public function test_the_span_is_the_overlap_or_the_time_between(string $aFrom, string $aUntil, string $bFrom, string $bUntil, string $from, string $until): void
    {
        $at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable("2026-12-10 {$time}:00 UTC");

        $span = ConflictTraceRules::span($at($aFrom), $at($aUntil), $at($bFrom), $at($bUntil));

        self::assertEquals([$at($from), $at($until)], $span);
    }

    public function test_a_save_opens_new_obstacles_and_resolves_the_records_without_one(): void
    {
        self::assertSame(['opened' => ['c'], 'resolved' => ['a']], ConflictTraceRules::step(['a', 'b'], ['b', 'c', 'c']));
        self::assertSame(['opened' => [], 'resolved' => []], ConflictTraceRules::step(['a'], ['a']));
        self::assertSame(['opened' => ['a', 'b'], 'resolved' => []], ConflictTraceRules::step([], ['a', 'b']));
        self::assertSame(['opened' => [], 'resolved' => ['a', 'b']], ConflictTraceRules::step(['a', 'b'], []));
    }

    /** @return iterable<string, array{bool, bool, bool, bool, list<string>, string}> */
    public static function resolutions(): iterable
    {
        yield 'a deleted event' => [true, false, false, true, [], 'deleted'];
        yield 'a removed blocked period' => [true, true, false, true, [], 'removed_blocked_period'];
        yield 'a deletion wins over everything' => [true, false, true, false, ['start'], 'deleted'];
        yield 'a cancellation' => [false, false, true, true, [], 'cancelled'];
        yield 'a cancellation wins over a changed resource' => [false, false, true, false, ['rooms', 'start'], 'cancelled'];
        yield 'a blocked period that is only changed' => [false, true, false, true, ['end'], 'changed_time'];
        yield 'the resource is no longer named' => [false, false, false, false, ['rooms'], 'changed_resource'];
        yield 'a changed resource wins over a changed time' => [false, false, false, false, ['start', 'rooms'], 'changed_resource'];
        yield 'a changed start' => [false, false, false, true, ['start'], 'changed_time'];
        yield 'a changed end' => [false, false, false, true, ['end'], 'changed_time'];
        yield 'another room added while the resource stays' => [false, false, false, true, ['rooms'], 'other'];
        yield 'nothing of the booking changed' => [false, false, false, true, [], 'other'];
    }

    /** @param list<string> $changed */
    #[DataProvider('resolutions')]
    public function test_a_resolution_is_named_by_the_first_change_that_applies(bool $deleted, bool $blocked, bool $cancelled, bool $named, array $changed, string $resolution): void
    {
        self::assertSame($resolution, ConflictTraceRules::resolution($deleted, $blocked, $cancelled, $named, $changed));
        self::assertNotNull(ConflictResolution::tryFrom($resolution));
    }

    public function test_every_resolution_of_the_rules_is_one_of_the_contract(): void
    {
        self::assertSame(
            [ConflictTraceRules::CHANGED_TIME, ConflictTraceRules::CHANGED_RESOURCE, ConflictTraceRules::CANCELLED, ConflictTraceRules::REMOVED_BLOCKED_PERIOD, ConflictTraceRules::DELETED, ConflictTraceRules::OTHER],
            array_map(static fn (ConflictResolution $resolution): string => $resolution->value, ConflictResolution::cases()),
        );
    }

    public function test_the_period_is_a_number_of_days_in_its_range_or_the_default(): void
    {
        self::assertSame(365, ConflictTraceRules::period(null));
        self::assertSame(365, ConflictTraceRules::period(''));
        self::assertSame(365, ConflictTraceRules::period('0'));
        self::assertSame(365, ConflictTraceRules::period('3651'));
        self::assertSame(365, ConflictTraceRules::period('12 days'));
        self::assertSame(365, ConflictTraceRules::period('-5'));
        self::assertSame(365, ConflictTraceRules::period('99999'));
        self::assertSame(1, ConflictTraceRules::period('1'));
        self::assertSame(3650, ConflictTraceRules::period('3650'));
        self::assertSame(90, ConflictTraceRules::period('90'));

        self::assertTrue(ConflictTraceRules::validPeriod(1));
        self::assertTrue(ConflictTraceRules::validPeriod(3650));
        self::assertFalse(ConflictTraceRules::validPeriod(0));
        self::assertFalse(ConflictTraceRules::validPeriod(3651));
        self::assertFalse(ConflictTraceRules::validPeriod(null));
        self::assertSame([BookingConflicts::PERIOD_MIN, BookingConflicts::PERIOD_MAX], [ConflictTraceRules::PERIOD_MIN, ConflictTraceRules::PERIOD_MAX]);
    }

    public function test_the_states_of_a_booking_are_open_resolved_or_both(): void
    {
        self::assertSame([], ConflictTraceRules::states([]));
        self::assertSame(['open'], ConflictTraceRules::states([false, false]));
        self::assertSame(['resolved'], ConflictTraceRules::states([true]));
        self::assertSame(['open', 'resolved'], ConflictTraceRules::states([true, false]));
    }

    public function test_a_record_is_read_from_either_booking(): void
    {
        $at = new DateTimeImmutable('2026-12-10 10:00:00 UTC');
        $record = new ConflictRecord(1, ObstacleType::Soft, ResourceKind::Room, 4, 9, 7, 8, $at, $at, $at, 2);

        self::assertSame([9, 4], [$record->against(4), $record->against(9)]);
        self::assertSame([7, 8], [$record->resourceOf(4), $record->resourceOf(9)]);
    }
}
