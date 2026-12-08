<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\FeedFormat;

/** A working feed address as it was presented (ADR-0102 item 5): its token, account, list and format. */
final readonly class FeedAccess
{
    public function __construct(
        public int $token,
        public int $account,
        public int $list,
        public FeedFormat $format,
        public string $scope,
    ) {}
}
