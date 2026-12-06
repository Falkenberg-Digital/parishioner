<?php

declare(strict_types=1);

namespace App\Platform\Audit;

/** Where an audited action came from. */
enum AuditChannel: string
{
    case Web = 'web';
    case Console = 'console';
    case Drain = 'drain';
}
