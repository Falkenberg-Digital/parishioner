<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** A working info monitor address, without its token (ADR-0101 item 1). */
final readonly class InfoMonitorAddress
{
    public function __construct(
        public int $list,
        public int $issuer,
        public int $issuedAt,
        public int $expiresAt,
        public ?int $lastUsedAt,
        public bool $works,
    ) {}
}
