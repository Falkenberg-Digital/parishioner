<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

use App\Modules\Lists\Contracts\ListDefinition;

/**
 * One figure of the dashboard about bookings (ADR-0108): the definition that counts them and the
 * number it found. The definition is the address of the figure: it shows the bookings behind it.
 */
final readonly class BookingFigure
{
    public function __construct(public ListDefinition $definition, public int $count) {}
}
