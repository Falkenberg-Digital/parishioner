<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Modules\People\Contracts\People;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchSource;

/**
 * The people a quick search finds, by their names. Every signed-in reader sees the name of every
 * person of the directory (ADR-0044); contact data is neither searched nor shown.
 */
final readonly class PeopleSource implements SearchSource
{
    public const string KIND = 'people';

    public function __construct(private People $people) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage
    {
        $records = [];
        foreach ($this->people->everyone() as $id => $name) {
            $records[] = [new SearchHit('person', $id, $name->display()), []];
        }

        return Catalogue::page($question->words, $records, $offset, $limit);
    }

    public function facets(SearchQuestion $question): array
    {
        return [];
    }
}
