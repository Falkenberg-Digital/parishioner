<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * One line of the micro statistic of a column (FR-LST-052, FR-LST-053): a value of the attribute,
 * the number of bookings that have it, and the number of distinct days those bookings occupy.
 */
final readonly class ListTally
{
    /** @param  int|string|null  $value  the value as a criterion on the attribute names it; null for the bookings without one */
    public function __construct(public int|string|null $value, public int $bookings, public int $days) {}
}
