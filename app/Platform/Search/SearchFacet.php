<?php

declare(strict_types=1);

namespace App\Platform\Search;

/**
 * A filter a source offers among its hits (ADR-0082 item 10): its stable name and the values that
 * occur, each with its number of hits and, for a record, the name the reader sees; the page
 * names the other values itself.
 */
final readonly class SearchFacet
{
    /** @param  list<array{value: string, label: ?string, count: int}>  $values  most frequent first */
    public function __construct(public string $name, public array $values) {}
}
