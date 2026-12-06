<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A token just issued or rotated: the only moment its value exists outside the consumer (ADR-0045 item 1). */
final readonly class IssuedToken
{
    public function __construct(public int $id, public string $value, public int $expiresAt) {}

    /** @return array<string, int|string> */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'expiresAt' => $this->expiresAt];
    }
}
