<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What kind of value a fact of a booking holds; it decides which tests fit it (ADR-0077 item 7). */
enum FactShape: string
{
    case Text = 'text';
    case Value = 'value';
    case Instant = 'instant';
    case Number = 'number';
    case Flag = 'flag';
    case Set = 'set';
}
