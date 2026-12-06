<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** What another module or an adapter may know of an account. */
final readonly class AccountSummary
{
    public function __construct(
        public int $id,
        public int $personId,
        public string $username,
        public AccountStatus $status,
        public bool $twoFactorEnabled,
        public bool $mustChangePassword = false,
        public ?string $language = null,
    ) {}
}
