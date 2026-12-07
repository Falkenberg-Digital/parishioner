<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * What a personal page shows (ADR-0084 items 7 to 9): the person, the period as local days
 * `Y-m-d`, the assignments by start, whether there are more than are shown, and the Unix second up
 * to which the address works.
 */
final readonly class PersonalPage
{
    /** @param  list<PersonalAssignment>  $assignments */
    public function __construct(
        public int $person,
        public string $from,
        public string $until,
        public array $assignments,
        public bool $more,
        public int $expiresAt,
    ) {}
}
