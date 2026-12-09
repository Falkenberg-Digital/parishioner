<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * A stored booking (ADR-0050). Instants are UTC; text that was not given is null. The fields of
 * other kinds are null or empty. Roles and services keep the order they were given in (ADR-0052). Each approval
 * holds one of the five states (ADR-0056 item 2). A rental status and a block reason are catalog
 * entries, and a renter a person of the directory (ADR-0057). An event may carry a registration
 * deadline and contact (ADR-0104 item 2).
 */
final readonly class Booking
{
    /**
     * @param  list<int>  $parishes
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @param  list<int>  $contributors
     * @param  list<int>  $publicationAreas
     * @param  list<int>  $printChannels  the print channels of an event or a rental (ADR-0098 item 3)
     * @param  list<int>  $advertisingChannels  the advertising channels of an event or a rental
     * @param  list<BookingAssignment>  $roles
     * @param  list<BookingAssignment>  $services
     */
    public function __construct(
        public int $id,
        public BookingKind $kind,
        public string $title,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public ?string $shortTitle,
        public ?string $topic,
        public ?string $description,
        public ?string $internalRemarks,
        public ?EventStatus $status,
        public ?int $organizer,
        public bool $contactInternalOnly,
        public ?int $rentalStatus,
        public ?string $externalPartyName,
        public ?string $externalPartyContact,
        public ?int $blockReason,
        public ?string $blockNote,
        public array $parishes,
        public array $rooms,
        public array $equipment,
        public int $createdBy,
        public DateTimeImmutable $createdAt,
        public int $lastChangedBy,
        public DateTimeImmutable $lastChangedAt,
        public ?int $deletedBy = null,
        public ?DateTimeImmutable $deletedAt = null,
        public array $contributors = [],
        public array $roles = [],
        public array $services = [],
        public bool $publishWebsite = false,
        public bool $publishLocalPress = false,
        public bool $publishNoticeBoard = false,
        public ApprovalState $roomApproval = ApprovalState::NotRequired,
        public ApprovalState $equipmentApproval = ApprovalState::NotRequired,
        public ?int $renter = null,
        public ?int $series = null,
        public ?string $seriesDate = null,
        public array $publicationAreas = [],
        public array $printChannels = [],
        public array $advertisingChannels = [],
        public ?DateTimeImmutable $registrationDeadline = null,
        public ?int $registrationPerson = null,
    ) {}
}
