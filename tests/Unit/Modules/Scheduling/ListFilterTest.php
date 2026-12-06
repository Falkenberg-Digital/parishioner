<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Application\ListFilter;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Domain\ColourRules;
use App\Modules\Scheduling\Domain\ListCriteria;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The list criteria applied to bookings (FR-BKG-032, ADR-0064 item 6). */
#[CoversClass(ListFilter::class)]
#[UsesClass(ListCriteria::class)]
#[UsesClass(ColourRules::class)]
#[UsesClass(Booking::class)]
final class ListFilterTest extends TestCase
{
    private static function booking(BookingKind $kind, ?EventStatus $status = null, ?int $rentalStatus = null, ?int $blockReason = null): Booking
    {
        $at = new DateTimeImmutable('2026-12-20 17:00:00 UTC');

        return new Booking(1, $kind, 'Adventskonzert', $at, $at->modify('+1 hour'), null, null, null, null, $status, null, false, $rentalStatus, null, null, $blockReason, null, [3], [10], [20], 1, $at, 1, $at, publicationAreas: [7]);
    }

    #[Requirement('FR-BKG-032')]
    public function test_it_offers_the_criteria_in_order_with_their_applicable_kinds(): void
    {
        $filter = new ListFilter;

        self::assertSame(['booking_kind', 'parishes', 'rooms', 'equipment', 'status', 'publication_areas', 'occurrence_position', 'rental_status', 'blocked_reason', 'room_conflicts', 'equipment_conflicts'], $filter->criteria());
        self::assertSame(['rental'], $filter->appliesTo('rental_status'));
        self::assertSame([], $filter->appliesTo('colour'));
        self::assertSame(['rooms' => ['10']], $filter->filter(['rooms' => [10], 'colour' => 'red']));
        self::assertSame('status', $filter->refused(['booking_kind' => ['rental'], 'status' => ['planned']]));
        self::assertNull($filter->refused(['status' => ['planned']]));
    }

    #[Requirement('FR-BKG-032')]
    #[Requirement('FR-EVT-021')]
    public function test_it_reads_every_criterion_from_the_booking(): void
    {
        $filter = new ListFilter;
        $event = self::booking(BookingKind::Event, EventStatus::Planned);

        self::assertTrue($filter->matches(['booking_kind' => ['event'], 'parishes' => ['3'], 'rooms' => ['10'], 'equipment' => ['20'], 'status' => ['planned'], 'publication_areas' => ['7'], 'occurrence_position' => ['first']], $event, 'first'));
        self::assertFalse($filter->matches(['occurrence_position' => ['first']], $event, 'member'));
        self::assertFalse($filter->matches(['publication_areas' => ['none']], $event, 'none'));
        self::assertTrue($filter->matches(['rental_status' => ['5']], self::booking(BookingKind::Rental, null, 5), 'none'));
        self::assertFalse($filter->matches(['rental_status' => ['5']], $event, 'none'));
        self::assertTrue($filter->matches(['blocked_reason' => ['8']], self::booking(BookingKind::BlockedPeriod, null, null, 8), 'none'));
        self::assertFalse($filter->matches(['blocked_reason' => ['9']], self::booking(BookingKind::BlockedPeriod, null, null, 8), 'none'));
        self::assertTrue($filter->matches(['room_conflicts' => ['open']], $event, 'none', ['rooms' => ['open'], 'equipment' => []]));
        self::assertFalse($filter->matches(['equipment_conflicts' => ['open']], $event, 'none', ['rooms' => ['open'], 'equipment' => []]));
        self::assertTrue($filter->matches(['equipment_conflicts' => ['resolved']], $event, 'none', ['equipment' => ['resolved']]));
        self::assertFalse($filter->matches(['room_conflicts' => ['open']], $event, 'none'));
    }

    #[Requirement('FR-SER-016')]
    public function test_it_marks_the_bookings_a_colour_rule_names(): void
    {
        $filter = new ListFilter;
        $at = new DateTimeImmutable('2026-12-20 10:00:00 UTC');
        $booking = static fn (int $id, ?int $series): Booking => new Booking($id, BookingKind::Event, 'Probe', $at, $at->modify('+1 hour'), null, null, null, null, EventStatus::Planned, null, false, null, null, null, null, null, [], [], [], 1, $at, 1, $at, series: $series);
        $bookings = [$booking(1, null), $booking(2, 9), $booking(3, 9)];
        $positions = [2 => 'first', 3 => 'member'];

        self::assertSame(['single', 'series_member', 'first_occurrence'], $filter->colourRules());
        self::assertSame([1], array_keys($filter->marks('single', $bookings, $positions)));
        self::assertSame([2, 3], array_keys($filter->marks('series_member', $bookings, $positions)));
        self::assertSame([2 => ['colour' => 1, 'stands' => 'first', 'number' => null]], $filter->marks('first_occurrence', $bookings, $positions));
    }
}
