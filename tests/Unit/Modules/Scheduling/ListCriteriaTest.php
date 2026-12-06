<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\ListCriteria;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The criteria of the booking list and their applicable kinds (FR-BKG-032, ADR-0064). */
#[CoversClass(ListCriteria::class)]
final class ListCriteriaTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return array{kind: string, parishes: list<int>, rooms: list<int>, equipment: list<int>, status: ?string, publicationAreas: list<int>, position: string, rentalStatus: ?int, blockReason: ?int, roomConflicts: list<string>, equipmentConflicts: list<string>}
     */
    private static function booking(string $kind, array $changes = []): array
    {
        /** @var array{kind: string, parishes: list<int>, rooms: list<int>, equipment: list<int>, status: ?string, publicationAreas: list<int>, position: string, rentalStatus: ?int, blockReason: ?int, roomConflicts: list<string>, equipmentConflicts: list<string>} */
        return [
            'kind' => $kind,
            'parishes' => [1],
            'rooms' => [10],
            'equipment' => [],
            'status' => $kind === 'event' ? 'planned' : null,
            'publicationAreas' => [],
            'position' => 'none',
            'rentalStatus' => $kind === 'rental' ? 5 : null,
            'blockReason' => $kind === 'blocked_period' ? 7 : null,
            'roomConflicts' => [],
            'equipmentConflicts' => [],
            ...$changes,
        ];
    }

    /**
     * @param  array<string, list<string>>  $filter
     * @return list<string> the kinds of the three sample bookings the filter returns
     */
    private static function returned(array $filter): array
    {
        return array_values(array_filter(['event', 'rental', 'blocked_period'], static fn (string $kind): bool => ListCriteria::matches($filter, self::booking($kind))));
    }

    #[Requirement('FR-BKG-032')]
    public function test_a_criterion_returns_no_booking_of_a_kind_it_does_not_apply_to(): void
    {
        self::assertSame(['event'], self::returned(['status' => ['planned']]));
        self::assertSame(['event'], self::returned(['publication_areas' => [ListCriteria::NO_AREA]]));
        self::assertSame(['event'], self::returned(['occurrence_position' => ['none']]));
        self::assertSame(['rental'], self::returned(['rental_status' => ['5']]));
        self::assertSame(['blocked_period'], self::returned(['blocked_reason' => ['7']]));
    }

    #[Requirement('FR-BKG-032')]
    public function test_a_criterion_that_applies_returns_rentals_and_blocked_periods_like_events(): void
    {
        self::assertSame(['event', 'rental', 'blocked_period'], self::returned([]));
        self::assertSame(['event', 'rental', 'blocked_period'], self::returned(['parishes' => ['1', '2'], 'rooms' => ['10']]));
        self::assertSame(['rental', 'blocked_period'], self::returned(['booking_kind' => ['rental', 'blocked_period'], 'rooms' => ['10']]));
        self::assertSame([], self::returned(['rooms' => ['11']]));
        self::assertSame([], self::returned(['equipment' => ['3']]));
        self::assertTrue(ListCriteria::matches(['equipment' => ['3']], self::booking('blocked_period', ['equipment' => [3, 4]])));
    }

    #[Requirement('FR-BKG-032')]
    public function test_criteria_are_combined_with_and_so_the_kinds_are_those_every_criterion_applies_to(): void
    {
        self::assertSame(['event'], ListCriteria::kinds(['status' => ['planned'], 'parishes' => ['1']]));
        self::assertSame([], ListCriteria::kinds(['status' => ['planned'], 'rental_status' => ['5']]));
        self::assertSame(['rental'], ListCriteria::kinds(['booking_kind' => ['rental', 'event'], 'rental_status' => ['5']]));
        self::assertSame(['event', 'rental', 'blocked_period'], ListCriteria::kinds([]));
        self::assertSame([], self::returned(['status' => ['planned'], 'rental_status' => ['5']]));
        self::assertSame([], self::returned(['status' => ['confirmed']]));
    }

    /** @return iterable<string, array{array<string, list<string>>, ?string}> */
    public static function filters(): iterable
    {
        yield 'no kind asked' => [['status' => ['planned']], null];
        yield 'status on rentals' => [['booking_kind' => ['rental'], 'status' => ['planned']], 'status'];
        yield 'status on rentals and events' => [['booking_kind' => ['rental', 'event'], 'status' => ['planned']], null];
        yield 'rental status on blocked periods' => [['booking_kind' => ['blocked_period'], 'rental_status' => ['5']], 'rental_status'];
        yield 'reason on events' => [['booking_kind' => ['event'], 'blocked_reason' => ['7']], 'blocked_reason'];
        yield 'areas on blocked periods' => [['booking_kind' => ['blocked_period'], 'publication_areas' => ['none']], 'publication_areas'];
        yield 'rooms on anything' => [['booking_kind' => ['blocked_period'], 'rooms' => ['10']], null];
    }

    /** @param array<string, list<string>> $filter */
    #[DataProvider('filters')]
    #[Requirement('FR-BKG-032')]
    public function test_a_criterion_on_a_kind_it_does_not_apply_to_is_refused(array $filter, ?string $refused): void
    {
        self::assertSame($refused, ListCriteria::refused($filter));
        if ($refused !== null) {
            self::assertSame([], self::returned($filter));
        }
    }

    #[Requirement('FR-EVT-021')]
    public function test_events_are_found_by_their_areas_or_by_having_none(): void
    {
        $with = self::booking('event', ['publicationAreas' => [3, 4]]);

        self::assertTrue(ListCriteria::matches(['publication_areas' => ['4']], $with));
        self::assertFalse(ListCriteria::matches(['publication_areas' => ['none']], $with));
        self::assertTrue(ListCriteria::matches(['publication_areas' => ['none', '3']], $with));
        self::assertTrue(ListCriteria::matches(['publication_areas' => ['none']], self::booking('event')));
        self::assertFalse(ListCriteria::matches(['publication_areas' => ['5']], self::booking('event')));
    }

    #[Requirement('FR-BKG-032')]
    public function test_events_are_found_by_their_place_in_a_series(): void
    {
        self::assertTrue(ListCriteria::matches(['occurrence_position' => ['first', 'member']], self::booking('event', ['position' => 'first'])));
        self::assertFalse(ListCriteria::matches(['occurrence_position' => ['first']], self::booking('event', ['position' => 'member'])));
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-017')]
    public function test_bookings_of_every_kind_are_found_by_the_conflicts_of_their_rooms_and_equipment(): void
    {
        $both = ['roomConflicts' => ['open', 'resolved'], 'equipmentConflicts' => ['resolved']];

        foreach (['event', 'rental', 'blocked_period'] as $kind) {
            self::assertTrue(ListCriteria::matches(['room_conflicts' => ['open']], self::booking($kind, $both)));
            self::assertTrue(ListCriteria::matches(['room_conflicts' => ['resolved']], self::booking($kind, $both)));
            self::assertFalse(ListCriteria::matches(['equipment_conflicts' => ['open']], self::booking($kind, $both)));
            self::assertTrue(ListCriteria::matches(['equipment_conflicts' => ['open', 'resolved']], self::booking($kind, $both)));
            self::assertTrue(ListCriteria::matches(['room_conflicts' => ['open'], 'equipment_conflicts' => ['resolved']], self::booking($kind, $both)));
            self::assertFalse(ListCriteria::matches(['room_conflicts' => ['open']], self::booking($kind)));
            self::assertFalse(ListCriteria::matches(['equipment_conflicts' => ['resolved']], self::booking($kind, ['roomConflicts' => ['resolved']])));
        }
        self::assertSame(['event', 'rental', 'blocked_period'], ListCriteria::APPLIES['room_conflicts']);
        self::assertSame(['event', 'rental', 'blocked_period'], ListCriteria::APPLIES['equipment_conflicts']);
    }

    public function test_the_filter_keeps_known_criteria_with_values_as_text(): void
    {
        self::assertSame(
            ['booking_kind' => ['event'], 'parishes' => ['3', '4'], 'status' => ['planned']],
            ListCriteria::filter(['status' => 'planned', 'parishes' => [3, ' 4 ', 3, '', null], 'booking_kind' => ['event'], 'rooms' => [], 'page' => '2', 'equipment' => [[1]]]),
        );
        self::assertSame(['event'], ListCriteria::APPLIES['status']);
    }
}
