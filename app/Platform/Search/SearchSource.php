<?php

declare(strict_types=1);

namespace App\Platform\Search;

/**
 * One kind of content the quick search covers (FR-SRC-025, ADR-0082 item 4). Sources are registered
 * under `TAG`; the page asks all of them and knows none by name. A source returns only what its
 * reader may see (ADR-0082 item 5).
 */
interface SearchSource
{
    public const string TAG = 'search.sources';

    /** The stable name of the kind, as the address carries it. */
    public function kind(): string;

    /** The hits of the kind in their order (ADR-0082 item 6), from `offset`, at most `limit`, with the number of all of them. */
    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage;

    /**
     * The filters the hits can be narrowed by, each counted among the hits the other chosen filters leave.
     *
     * @return list<SearchFacet>
     */
    public function facets(SearchQuestion $question): array;
}
