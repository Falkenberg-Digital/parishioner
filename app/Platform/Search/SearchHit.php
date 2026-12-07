<?php

declare(strict_types=1);

namespace App\Platform\Search;

/**
 * One record a search found (ADR-0082 item 4): what it is, its name as the reader sees it, a line
 * of detail, and whether its name matched every word.
 */
final readonly class SearchHit
{
    /**
     * @param  string  $type  what the record is, such as `booking` or `room`; the page decides where it leads
     * @param  list<string>  $details  what tells the record from others of its name
     * @param  ?int  $start  for a record in time: its start in Unix seconds
     * @param  bool  $ended  for a record in time: whether it has ended
     * @param  ?string  $tag  a stable name that sorts the record within its kind, such as the booking kind
     */
    public function __construct(
        public string $type,
        public int $id,
        public string $name,
        public array $details = [],
        public bool $named = true,
        public ?int $start = null,
        public bool $ended = false,
        public ?string $tag = null,
    ) {}
}
