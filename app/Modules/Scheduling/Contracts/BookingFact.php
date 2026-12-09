<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * What Scheduling stores about a booking and a query may test (ADR-0077 item 7). Instants are UTC,
 * written `Y-m-d H:i:s`; persons, rooms and catalog entries are named by their identifier.
 */
enum BookingFact: string
{
    case Title = 'title';
    case ShortTitle = 'short_title';
    case Topic = 'topic';
    case Description = 'description';
    case InternalRemarks = 'internal_remarks';

    case Kind = 'kind';
    case Status = 'status';
    case RoomApproval = 'room_approval';
    case EquipmentApproval = 'equipment_approval';
    case RentalStatus = 'rental_status';
    case BlockReason = 'block_reason';
    case Organizer = 'organizer';
    case Renter = 'renter';
    /** The registration contact of an event (ADR-0104 item 2). */
    case RegistrationPerson = 'registration_person';
    case Series = 'series';
    /** The account that created the booking. */
    case CreatedBy = 'created_by';
    case LastChangedBy = 'last_changed_by';
    /** A value of the enumeration Series position; the first is the earliest booking of its series. */
    case SeriesPosition = 'series_position';
    /** The weekday of the start in the tenant's time zone, 1 (Monday) to 7 (Sunday). */
    case Weekday = 'weekday';
    /** A value of WebPublicationState, under the tenant's room-approval rule (ADR-0098 item 10). */
    case WebPublication = 'web_publication';

    case Start = 'start';
    case End = 'end';
    case CreatedAt = 'created_at';
    case LastChangedAt = 'last_changed_at';
    /** The registration deadline of an event; a booking without one has no value (ADR-0104 item 2). */
    case RegistrationDeadline = 'registration_deadline';

    /** The length in minutes. */
    case Duration = 'duration';

    case ContactInternalOnly = 'contact_internal_only';
    case NoticeBoard = 'notice_board';
    case LocalPress = 'local_press';

    case Contributors = 'contributors';
    /** The persons assigned to a role; with a qualifier, to that role. */
    case RoleHolders = 'role_holders';
    /** The roles the booking has an assignment for. */
    case Roles = 'roles';
    case Services = 'services';
    case ServiceResponsibles = 'service_responsibles';
    case Parishes = 'parishes';
    case Rooms = 'rooms';
    case Buildings = 'buildings';
    case RoomGroups = 'room_groups';
    case Equipment = 'equipment';
    case PublicationAreas = 'publication_areas';
    case PrintChannels = 'print_channels';
    case AdvertisingChannels = 'advertising_channels';
    case DocumentTypes = 'document_types';
    /** The obstacle types of the open recorded conflicts on rooms (ADR-0069). */
    case RoomConflicts = 'room_conflicts';
    case EquipmentConflicts = 'equipment_conflicts';
    /** The obstacle types of the recorded conflicts on rooms that were resolved within the tenant's period (ADR-0080 item 15). */
    case RoomConflictsResolved = 'room_conflicts_resolved';
    case EquipmentConflictsResolved = 'equipment_conflicts_resolved';

    public function shape(): FactShape
    {
        return match ($this) {
            self::Title, self::ShortTitle, self::Topic, self::Description, self::InternalRemarks => FactShape::Text,
            self::Kind, self::Status, self::RoomApproval, self::EquipmentApproval, self::RentalStatus, self::BlockReason, self::Organizer, self::Renter, self::RegistrationPerson, self::Series, self::CreatedBy, self::LastChangedBy, self::SeriesPosition, self::Weekday, self::WebPublication => FactShape::Value,
            self::Start, self::End, self::CreatedAt, self::LastChangedAt, self::RegistrationDeadline => FactShape::Instant,
            self::Duration => FactShape::Number,
            self::ContactInternalOnly, self::NoticeBoard, self::LocalPress => FactShape::Flag,
            default => FactShape::Set,
        };
    }
}
