<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A booking as a form or an interface sends it, before it is checked (ADR-0050 items 4 to 6).
 * Times are wall times of the tenant's time zone as `Y-m-d H:i`; a duration in minutes may stand in
 * for the end. The fields of other kinds are ignored: contributors, roles and services belong to
 * events, the publication flags to events and rentals (ADR-0052). A rental status and a block reason are
 * entries of their catalogs, and the renter of a rental a person of the directory (ADR-0057). The
 * registration deadline (a wall time, or a date for 23:59 that day) and contact of an event count
 * only while the tenant has the registration module on (ADR-0104 item 2).
 */
final readonly class BookingDraft
{
    /**
     * @param  list<int>  $parishes
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @param  list<int>  $contributors
     * @param  list<BookingAssignment>  $roles
     * @param  list<BookingAssignment>  $services
     * @param  list<int>  $publicationAreas  the publication areas of an event or a rental (FR-EVT-021, ADR-0063)
     * @param  list<int>  $printChannels  the print channels of an event or a rental (ADR-0098 item 3)
     * @param  list<int>  $advertisingChannels  the advertising channels of an event or a rental
     * @param  list<string>  $confirmed  the keys of the warnings the user confirmed (ADR-0055 item 5)
     */
    public function __construct(
        public BookingKind $kind,
        public string $title,
        public string $start,
        public ?string $end = null,
        public ?int $durationMinutes = null,
        public string $shortTitle = '',
        public string $topic = '',
        public string $description = '',
        public string $internalRemarks = '',
        public ?EventStatus $status = null,
        public ?int $organizer = null,
        public bool $contactInternalOnly = false,
        public ?int $rentalStatus = null,
        public string $externalPartyName = '',
        public string $externalPartyContact = '',
        public ?int $blockReason = null,
        public string $blockNote = '',
        public array $parishes = [],
        public array $rooms = [],
        public array $equipment = [],
        public array $contributors = [],
        public array $roles = [],
        public array $services = [],
        public bool $publishWebsite = false,
        public bool $publishLocalPress = false,
        public bool $publishNoticeBoard = false,
        public array $confirmed = [],
        public ?int $renter = null,
        public ?int $series = null,
        public ?string $seriesDate = null,
        public array $publicationAreas = [],
        public array $printChannels = [],
        public array $advertisingChannels = [],
        public string $registrationDeadline = '',
        public ?int $registrationPerson = null,
    ) {}
}
