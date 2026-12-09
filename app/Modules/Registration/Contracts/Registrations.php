<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

/**
 * The registration requests of events (FR-REG-007 to FR-REG-012, ADR-0104 items 5 to 7). Requests
 * exist only while the tenant has the registration module on; they are recorded by an account that
 * may edit the booking or by the account of its registration contact, and never leave the staff
 * interface.
 */
interface Registrations
{
    public const int NAME_LENGTH = 200;

    public const int EMAIL_LENGTH = 254;

    public const int PHONE_LENGTH = 50;

    /** The requests of an event for one reader, or null when the module is off or it is no event. */
    public function of(int $booking, int $account): ?RegistrationList;

    /** Records a request with the status requested; the id of the request, or why not. */
    public function record(int $booking, RegistrationDraft $draft, int $account): int|RegistrationProblem;

    /** Gives a request another status, audited with the account and the time (FR-REG-008 criterion 3). */
    public function changeStatus(int $entry, RegistrationStatus $status, int $account): ?RegistrationProblem;
}
