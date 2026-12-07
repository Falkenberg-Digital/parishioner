<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Adapters\Http\Lists\ListNames;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedLists;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchSource;

/**
 * The saved lists a quick search finds, by their names in the reader's language and by their
 * descriptions: the lists the reader may see (ADR-0079 item 2) that are not archived.
 */
final readonly class ListSource implements SearchSource
{
    public const string KIND = 'lists';

    public function __construct(private SavedLists $lists, private ListNames $names) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage
    {
        $reader = new ListReader($question->reader->account, $question->reader->person, $question->reader->administers);
        $records = [];
        foreach ($this->lists->visible($reader) as $list) {
            if (! $list->archived) {
                $described = $list->description !== null && $list->description !== '';
                $records[] = [new SearchHit('list', $list->id, $this->names->of($list), $described ? [$list->description] : []), [$list->description]];
            }
        }

        return Catalogue::page($question->words, $records, $offset, $limit);
    }

    public function facets(SearchQuestion $question): array
    {
        return [];
    }
}
