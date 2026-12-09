<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

/** The status of a registration request (FR-REG-008): a new request is requested. */
enum RegistrationStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Waitlisted = 'waitlisted';
}
