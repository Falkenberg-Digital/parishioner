<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Who or what a service names on a booking (FR-EVT-044 criterion 4, ADR-0049 item 4). */
enum ServiceCarries: string
{
    case Team = 'team';
    case Person = 'person';
    case Text = 'text';
}
