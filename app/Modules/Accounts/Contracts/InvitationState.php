<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Where an invitation stands (FR-USR-029, ADR-0037 item 3). Only an open one can be accepted. */
enum InvitationState: string
{
    case Open = 'open';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';
    case Accepted = 'accepted';
}
