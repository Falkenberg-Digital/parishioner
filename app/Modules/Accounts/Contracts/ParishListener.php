<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * Hears of a parish that was added, in the transaction that adds it (ADR-0092 item 3): People gives
 * a new parish the person groups of its template (FR-DIR-011, FR-ADM-024). A module registers its
 * listener under the container tag `accounts.parish-listeners`.
 */
interface ParishListener
{
    public const string TAG = 'accounts.parish-listeners';

    public function parishAdded(int $parish): void;
}
