<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** An invitation as the administration lists it; instants are Unix seconds. */
final readonly class InvitationSummary
{
    public function __construct(
        public int $id,
        public int $personId,
        public string $language,
        public int $createdAt,
        public int $expiresAt,
        public ?int $sentAt,
        public InvitationState $state,
    ) {}
}
