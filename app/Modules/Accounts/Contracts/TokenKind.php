<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** What an access token is for (NFR-SEC-017, ADR-0045 item 2). */
enum TokenKind: string
{
    case Feed = 'feed';
    case PersonalPage = 'personal_page';
    case Machine = 'machine';
    case InfoMonitor = 'info_monitor';

    /** How long a token of this kind lives from its issue or rotation (ADR-0046), as a date modifier. */
    public function lifetime(): string
    {
        return match ($this) {
            self::Feed => '+12 months',
            self::PersonalPage => '+90 days',
            self::Machine => '+30 days',
            // A screen nobody watches day to day, like a calendar subscription (ADR-0101 item 2).
            self::InfoMonitor => '+12 months',
        };
    }

    /**
     * How long the previous token keeps working after a rotation (ADR-0045 item 8): a day for the
     * consumers nobody watches, none for a personal page (FR-USR-026) and an info monitor, whose
     * address the administrator issues again on purpose (ADR-0101 item 2).
     */
    public function overlapSeconds(): int
    {
        return $this === self::PersonalPage || $this === self::InfoMonitor ? 0 : 86_400;
    }

    /** The interface text that names the kind. */
    public function label(): string
    {
        return 'tokens.kind.'.$this->value;
    }
}
