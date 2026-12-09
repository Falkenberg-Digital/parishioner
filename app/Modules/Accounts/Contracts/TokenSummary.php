<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * An access token as its holder sees it in the list: never its value (ADR-0045 item 6). Times are Unix
 * seconds; `uses` counts the requests it answered (ADR-0102 item 12).
 */
final readonly class TokenSummary
{
    public function __construct(
        public int $id,
        public TokenKind $kind,
        public string $label,
        public int $createdAt,
        public int $expiresAt,
        public ?int $lastUsedAt,
        public TokenState $state,
        public string $scope = '',
        public int $uses = 0,
    ) {}
}
