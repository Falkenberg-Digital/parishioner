<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why a traffic light is not saved (FR-LST-067, FR-LST-069, FR-LST-075, ADR-0083 items 3 and 9). */
enum TrafficLightFault: string
{
    case NoCondition = 'no_condition';
    case TooManyConditions = 'too_many_conditions';
    case Boundary = 'boundary';
    case Colour = 'colour';
    case Label = 'label';
    case SameBoundary = 'same_boundary';
    case Uncovered = 'uncovered';
    case TooManyLights = 'too_many_lights';
}
