<?php

declare(strict_types=1);

namespace App\Platform\Audit;

/**
 * The current tenant's audit trail (ADR-0035): what changed, recorded inside the transaction of the
 * change. The actor and the source come from the context, never from the caller.
 */
interface AuditTrail
{
    /**
     * Records an action on a record. Values are what the record held before and after; they never
     * hold a secret (a password, a second-factor key, a recovery code or a token).
     *
     * @param  string  $action  `area.verb`, for example `accounts.permissions-changed`
     * @param  string  $subjectType  the kind of record, for example `account` or `setting`
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, string $subjectType, int|string|null $subjectId, ?array $before = null, ?array $after = null): void;

    /** @return list<string> the actions the trail holds, in alphabetical order */
    public function actions(): array;

    /** The records that match, newest first, and how many match in all. */
    public function search(AuditFilter $filter, int $page, int $perPage): AuditPage;
}
