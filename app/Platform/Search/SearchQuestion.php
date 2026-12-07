<?php

declare(strict_types=1);

namespace App\Platform\Search;

/**
 * What a search source is asked (ADR-0082 item 4): the words, who reads, and the filters chosen
 * among the hits of its kind. A source ignores a filter it does not offer.
 */
final readonly class SearchQuestion
{
    /**
     * @param  list<string>  $words  from `SearchWords::of`
     * @param  array<string, string>  $filters  by the name of the filter, the chosen value
     */
    public function __construct(public array $words, public SearchReader $reader, public array $filters = []) {}

    /**
     * The same question with other filters.
     *
     * @param  array<string, string>  $filters
     */
    public function filtered(array $filters): self
    {
        return new self($this->words, $this->reader, $filters);
    }
}
