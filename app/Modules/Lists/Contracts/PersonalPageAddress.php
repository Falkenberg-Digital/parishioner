<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The address of a person's personal page as those who look after it see it (ADR-0084 items 2 to 6):
 * never the address itself. Times are Unix seconds. It does not work while its issuer is not active.
 */
final readonly class PersonalPageAddress
{
    public function __construct(
        public int $person,
        public int $issuer,
        public int $issuedAt,
        public int $expiresAt,
        public ?int $lastUsedAt,
        public bool $works,
    ) {}
}
