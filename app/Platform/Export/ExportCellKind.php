<?php

declare(strict_types=1);

namespace App\Platform\Export;

enum ExportCellKind
{
    case Text;
    case Instant;
    case Day;
    case Minutes;
    case Number;
}
