<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Modules\Scheduling\Domain\PublicationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The website publication state of a booking and the tenant's room-approval rule (ADR-0098 items 9 and 10). */
#[CoversClass(PublicationRules::class)]
final class PublicationRulesTest extends TestCase
{
    /** @return iterable<string, array{BookingKind, ?EventStatus, bool, bool, list<int>, ApprovalState, bool, WebPublicationState}> */
    public static function bookings(): iterable
    {
        yield 'an event ready for the website' => [BookingKind::Event, EventStatus::Confirmed, false, true, [3], ApprovalState::Approved, true, WebPublicationState::Ready];
        yield 'without the website flag' => [BookingKind::Event, EventStatus::Confirmed, false, false, [3], ApprovalState::Approved, true, WebPublicationState::NotFlagged];
        yield 'a cancelled event' => [BookingKind::Event, EventStatus::Cancelled, false, true, [3], ApprovalState::Approved, true, WebPublicationState::NotFlagged];
        yield 'a deleted event' => [BookingKind::Event, EventStatus::Confirmed, true, true, [3], ApprovalState::Approved, true, WebPublicationState::NotFlagged];
        yield 'a blocked period' => [BookingKind::BlockedPeriod, null, false, true, [3], ApprovalState::NotRequired, true, WebPublicationState::NotFlagged];
        yield 'without a publication area' => [BookingKind::Event, EventStatus::Planned, false, true, [], ApprovalState::NotApproved, true, WebPublicationState::NoArea];
        yield 'waiting for its room approval' => [BookingKind::Event, EventStatus::Planned, false, true, [3], ApprovalState::NotApproved, true, WebPublicationState::ApprovalOutstanding];
        yield 'waiting while the tenant does not require approval' => [BookingKind::Event, EventStatus::Planned, false, true, [3], ApprovalState::NotApproved, false, WebPublicationState::Ready];
        yield 'approved with a conflict' => [BookingKind::Event, EventStatus::Planned, false, true, [3], ApprovalState::ApprovedWithConflict, true, WebPublicationState::Ready];
        yield 'rooms that need no approval' => [BookingKind::Rental, null, false, true, [3], ApprovalState::NotRequired, true, WebPublicationState::Ready];
    }

    /** @param list<int> $areas */
    #[DataProvider('bookings')]
    #[Requirement('FR-PUB-051')]
    #[Requirement('FR-BKG-022')]
    #[Requirement('FR-PUB-049')]
    public function test_the_state_follows_the_flag_the_area_and_the_room_approval_the_tenant_requires(BookingKind $kind, ?EventStatus $status, bool $deleted, bool $flagged, array $areas, ApprovalState $rooms, bool $required, WebPublicationState $state): void
    {
        self::assertSame($state->value, PublicationRules::state($kind->value, $status?->value, $deleted, $flagged, $areas !== [], $rooms->value, $required));
    }

    public function test_the_states_are_those_of_the_contract(): void
    {
        self::assertSame(
            array_map(static fn (WebPublicationState $state): string => $state->value, WebPublicationState::cases()),
            [PublicationRules::NOT_FLAGGED, PublicationRules::NO_AREA, PublicationRules::APPROVAL_OUTSTANDING, PublicationRules::READY],
        );
    }

    #[Requirement('FR-ADM-028')]
    public function test_room_approval_is_required_until_the_tenant_turns_it_off(): void
    {
        self::assertTrue(PublicationRules::required(null));
        self::assertTrue(PublicationRules::required('1'));
        self::assertFalse(PublicationRules::required('0'));
    }
}
