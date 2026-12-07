<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * How one reader looks at a list at one moment (ADR-0080 items 4 to 6): who reads it, the order
 * they chose, and what they narrowed the result to. The narrowing joins the definition by "and";
 * a count and a page asked with the same view answer the same question.
 */
final readonly class ListView
{
    /**
     * @param  ?int  $reader  the person who reads the list, for a definition that names "me"; without one that value matches no booking
     * @param  list<ListSort>  $sort  the order instead of the definition's; none keeps the definition's
     * @param  array<string, list<int>>  $rankings  for a sort criterion on records, by its attribute: their identifiers in the order of their names as the reader sees them
     * @param  bool  $past  whether bookings that ended before today are included
     * @param  ?string  $text  words every booking must hold in its texts
     * @param  ?int  $parish  a parish every booking must be of
     * @param  ?string  $from  the first local day a booking may start on, YYYY-MM-DD
     * @param  ?string  $until  the last local day a booking may start on
     */
    public function __construct(
        public ?int $reader = null,
        public array $sort = [],
        public array $rankings = [],
        public bool $past = true,
        public ?string $text = null,
        public ?int $parish = null,
        public ?string $from = null,
        public ?string $until = null,
    ) {}
}
