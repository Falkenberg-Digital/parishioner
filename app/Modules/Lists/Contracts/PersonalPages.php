<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\IssuedToken;

/**
 * Personal pages (FR-LST-076 to FR-LST-080, ADR-0084): one read-only address per person that shows
 * that person's assignments without a sign-in. An account looks after the address of its own
 * person, an account that administers the tenant after everybody's.
 */
interface PersonalPages
{
    /** The most bookings a page shows. */
    public const int MAX_SHOWN = 500;

    /**
     * Issues the address of the person and ends every earlier one (ADR-0084 item 3). Null when the
     * actor may not, or there is no such person.
     */
    public function issue(ListReader $actor, int $person): ?IssuedToken;

    /** Revokes the address of the person; the number of tokens it ended, or null when the actor may not. */
    public function revoke(ListReader $actor, int $person): ?int;

    /** The address of the person that is neither revoked nor expired, or null. */
    public function address(int $person): ?PersonalPageAddress;

    /**
     * Every address that is neither revoked nor expired, newest first.
     *
     * @return list<PersonalPageAddress>
     */
    public function addresses(): array;

    /** The page a presented token opens; null for every token that opens none (ADR-0084 item 11). */
    public function open(string $token): ?PersonalPage;
}
