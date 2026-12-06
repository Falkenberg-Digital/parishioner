<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why a field of a booking is refused (FR-EVT-028, FR-EVT-029, ADR-0050, ADR-0051 item 7, ADR-0052). */
enum BookingProblem: string
{
    case Required = 'required';
    case TooLong = 'too_long';
    case InvalidTime = 'invalid_time';
    case EndNotAfterStart = 'end_not_after_start';
    case InvalidDuration = 'invalid_duration';
    case DurationMismatch = 'duration_mismatch';
    case UnknownParish = 'unknown_parish';
    case InactiveParish = 'inactive_parish';
    case UnknownPerson = 'unknown_person';
    case UnknownResource = 'unknown_resource';
    case InactiveResource = 'inactive_resource';
    case ResourceRequired = 'resource_required';
    case UnknownEntry = 'unknown_entry';
    case InactiveEntry = 'inactive_entry';
    case DuplicateAssignment = 'duplicate_assignment';
    case NotPermitted = 'not_permitted';
    case Conflict = 'conflict';
    case Unconfirmed = 'unconfirmed';
    case Resembles = 'resembles';
    case OneTarget = 'one_target';

    public function message(): string
    {
        return 'bookings.problem.'.$this->value;
    }
}
