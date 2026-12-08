<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * How one account receives its change notices (FR-USR-013 to FR-USR-015, ADR-0096 item 6): in the
 * inbox, by the daily digest, and at which address the digest goes when not at the primary one.
 */
final readonly class NoticeSettings
{
    public const int EMAIL_LENGTH = 254;

    public function __construct(
        public bool $inApp = true,
        public bool $digest = false,
        public ?string $alternativeEmail = null,
    ) {}
}
