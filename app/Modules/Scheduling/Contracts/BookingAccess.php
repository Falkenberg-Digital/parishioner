<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Modules\Accounts\Contracts\Permission;

/**
 * What one account may do with one booking (ADR-0051 items 2 to 4). When it may not edit, `missing`
 * names the permission that would let it (FR-EVT-036).
 */
final readonly class BookingAccess
{
    public function __construct(
        public bool $edit,
        public bool $delete,
        public bool $internal,
        public ?Permission $missing = null,
    ) {}
}
