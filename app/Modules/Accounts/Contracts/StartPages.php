<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** The start page of each account and the tenant's default view (FR-USR-016, ADR-0097). */
interface StartPages
{
    /** The account's own choice; `Default` when it made none. */
    public function of(int $account): StartPage;

    /** Stores the account's choice; audited when it changed. */
    public function choose(int $account, StartPage $page): void;

    /** The view the tenant has configured as default; `Default` is the system's home page. */
    public function tenantDefault(): StartPage;

    /** Sets the tenant's default view; audited by the settings. */
    public function setTenantDefault(StartPage $page): void;

    /** Where the account lands: its own choice, or the tenant's default when it chose `Default`. */
    public function landing(int $account): StartPage;
}
