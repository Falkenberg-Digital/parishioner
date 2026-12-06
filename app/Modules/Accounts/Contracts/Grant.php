<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A permission held by an account, for the whole tenant or for the listed parishes only (ADR-0034 item 2). */
final readonly class Grant
{
    /** @param list<int> $parishes empty for the whole tenant */
    public function __construct(public Permission $permission, public array $parishes = []) {}

    public function wholeTenant(): bool
    {
        return $this->parishes === [];
    }
}
