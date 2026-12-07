<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Modules\Accounts\Contracts\Parishes;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchSource;

/** The parishes a quick search finds, by name and short code; every signed-in reader sees them where a booking names its parishes. */
final readonly class ParishSource implements SearchSource
{
    public const string KIND = 'parishes';

    public function __construct(private Parishes $parishes) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage
    {
        $records = [];
        foreach ($this->parishes->all() as $parish) {
            $records[] = [new SearchHit('parish', $parish->id, $parish->name, [$parish->shortCode]), [$parish->shortCode]];
        }

        return Catalogue::page($question->words, $records, $offset, $limit);
    }

    public function facets(SearchQuestion $question): array
    {
        return [];
    }
}
