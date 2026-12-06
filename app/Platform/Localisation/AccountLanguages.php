<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/** The language an account chose for itself (ADR-0038 item 2); the Accounts module provides it. */
interface AccountLanguages
{
    /** A shipped locale, or null when the account chose none. */
    public function languageOf(int $account): ?string;
}
