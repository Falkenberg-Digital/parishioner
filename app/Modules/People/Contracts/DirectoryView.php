<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The three views of the directory (FR-DIR-016). */
enum DirectoryView: string
{
    case Alphabetical = 'alphabetical';
    case Grouped = 'grouped';
    case Archive = 'archive';
}
