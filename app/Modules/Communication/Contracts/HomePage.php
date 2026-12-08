<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The tenant's home page at the moment it was read (FR-PUB-028 to FR-PUB-033, ADR-0099 item 7): the
 * post of each filled slot by slot number, the published posts that hold no slot, and the slot count.
 */
final readonly class HomePage
{
    /**
     * @param  array<int, NewsPost>  $slots
     * @param  list<NewsPost>  $overview
     */
    public function __construct(public array $slots, public array $overview, public int $count) {}
}
