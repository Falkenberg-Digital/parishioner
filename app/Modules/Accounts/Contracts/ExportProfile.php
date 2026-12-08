<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A named set of export options of one account (FR-USR-018, ADR-0102 item 1). */
final readonly class ExportProfile
{
    public function __construct(
        public int $id,
        public string $name,
        public FeedFormat $feedFormat,
        public bool $isDefault,
    ) {}
}
