<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What became of one date of a series' list (FR-SER-013 criterion 1, ADR-0058 item 6). */
enum SeriesDateOutcome: string
{
    case Created = 'created';
    case Refused = 'refused';
    case Removed = 'removed';
    /** Left out because the date is a holiday the rule skips (FR-SER-010, ADR-0067 item 4). */
    case Skipped = 'skipped';
}
