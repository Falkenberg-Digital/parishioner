<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/**
 * The evaluation of ADR-0034 item 3, without storage: what an account's grants allow. An account
 * that is not active holds nothing; a request on a record of a parish needs a grant of the
 * permission that reaches that parish; a request on a record of no parish needs a grant of the
 * permission for the whole tenant. Everything else is denied (NFR-SEC-011, NFR-SEC-013).
 */
final readonly class Grants
{
    /** @param array<string, list<int>> $grants permission key to its parishes; an empty list is the whole tenant */
    public function __construct(private bool $active, private array $grants) {}

    public function allows(string $permission, ?int $parish): bool
    {
        if (! $this->active || ! array_key_exists($permission, $this->grants)) {
            return false;
        }
        $parishes = $this->grants[$permission];

        return $parishes === [] || ($parish !== null && in_array($parish, $parishes, true));
    }

    /** @return list<string> the permissions the account can use on some record */
    public function held(): array
    {
        return $this->active ? array_keys($this->grants) : [];
    }
}
