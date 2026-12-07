<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * A token of one kind that is neither revoked nor expired, with what it was issued for and by whom
 * (ADR-0084 item 13): never its value. It does not work while its issuer is not active (ADR-0045
 * item 4). Times are Unix seconds.
 */
final readonly class ScopedToken
{
    public function __construct(
        public int $id,
        public int $account,
        public string $scope,
        public int $createdAt,
        public int $expiresAt,
        public ?int $lastUsedAt,
        public bool $issuerActive,
    ) {}
}
