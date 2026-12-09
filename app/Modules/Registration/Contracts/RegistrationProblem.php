<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

/** Why a registration request was not recorded or changed (ADR-0104 item 5). */
enum RegistrationProblem: string
{
    /** The tenant has the registration module off, or the booking is not an event. */
    case Unavailable = 'unavailable';
    case NotPermitted = 'not_permitted';
    /** The deadline of the booking has passed (FR-REG-010). */
    case DeadlinePassed = 'deadline_passed';
    case NameRequired = 'name_required';
    case TooLong = 'too_long';
    case InvalidEmail = 'invalid_email';
    case UnknownPerson = 'unknown_person';

    /** The field of the form the problem belongs to. */
    public function field(): string
    {
        return match ($this) {
            self::NameRequired, self::TooLong => 'contact_name',
            self::InvalidEmail => 'contact_email',
            self::UnknownPerson => 'person',
            default => 'registration',
        };
    }
}
