<?php

declare(strict_types=1);

namespace App\Platform\Search;

/** The number of hits of a kind and some of them, in their order (ADR-0082 items 6 and 8). */
final readonly class SearchPage
{
    /** @param  list<SearchHit>  $hits */
    public function __construct(public int $total, public array $hits) {}

    /**
     * A page cut from all hits of a kind, for a source that holds them all.
     *
     * @param  list<SearchHit>  $hits  in their order
     */
    public static function cut(array $hits, int $offset, int $limit): self
    {
        return new self(count($hits), array_slice($hits, max(0, $offset), max(0, $limit)));
    }
}
