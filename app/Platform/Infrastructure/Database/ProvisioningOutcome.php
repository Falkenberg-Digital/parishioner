<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Database;

enum ProvisioningOutcome: string
{
    case Converted = 'converted';
    case AlreadyConverted = 'already converted';
}
