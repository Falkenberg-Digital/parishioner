<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Who may do what in the current tenant (ADR-0034): grants and their evaluation, read fresh on every call. */
interface Permissions
{
    /**
     * Whether the account may use the permission on a record of the parish, or on a record of no
     * parish when $parish is null.
     */
    public function allows(int $account, Permission $permission, ?int $parish = null): bool;

    /**
     * The permissions the account can use anywhere, for the interface to offer (NFR-SEC-015).
     *
     * @return list<Permission>
     */
    public function held(int $account): array;

    /** @return list<Grant> the account's grants, in the order of the permission set */
    public function grantsOf(int $account): array;

    /**
     * Replaces every grant of the account. Parishes that do not exist are refused, and so is a
     * deactivated parish that the grant did not name before (ADR-0039 item 6).
     *
     * @param  list<Grant>  $grants
     *
     * @throws \InvalidArgumentException when a grant names a parish that does not exist or adds a deactivated one
     */
    public function replace(int $account, array $grants): void;
}
