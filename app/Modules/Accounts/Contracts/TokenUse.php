<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A working token that was presented: who issued it, what for and until when it works, in Unix seconds (ADR-0084 item 13). */
final readonly class TokenUse
{
    public function __construct(public int $account, public string $scope, public int $expiresAt, public int $id = 0) {}
}
