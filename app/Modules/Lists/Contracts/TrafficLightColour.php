<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** The colour of a traffic-light condition (FR-LST-068); `hidden` shows no colour. */
enum TrafficLightColour: string
{
    case Green = 'green';
    case Amber = 'amber';
    case Red = 'red';
    case Hidden = 'hidden';
}
