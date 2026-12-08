<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\IssuedToken;
use SensitiveParameter;

/**
 * Info monitors fed by saved lists (FR-PUB-059, FR-LST-065, ADR-0100 item 13, ADR-0101): an address
 * per list, issued and revoked by an account that administers the tenant, that opens the bookings of
 * the list without a sign-in.
 */
interface InfoMonitors
{
    /** The most bookings a monitor shows (ADR-0101 item 4). */
    public const int MAX_SHOWN = 50;

    /** Issues the address of the list and ends an earlier one; null when the actor may not or cannot see the list. */
    public function issue(ListReader $actor, int $list): ?IssuedToken;

    /** Revokes the address of the list; the number of tokens it ended, or null when the actor may not. */
    public function revoke(ListReader $actor, int $list): ?int;

    /**
     * Every working address, newest first.
     *
     * @return list<InfoMonitorAddress>
     */
    public function addresses(): array;

    /**
     * The bookings a presented token shows: those of its list that have not ended, in the order of
     * the list. Null for every token that opens nothing.
     *
     * @return list<int>|null
     */
    public function open(#[SensitiveParameter] string $token): ?array;
}
