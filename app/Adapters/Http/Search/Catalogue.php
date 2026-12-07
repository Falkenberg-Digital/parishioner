<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchWords;
use Collator;

/**
 * The hits among records the application reads whole (ADR-0082 items 3 and 6): matched here by the
 * one rule, those whose name holds every word first, then by name as the reader's language orders
 * it, then by type and identifier.
 */
final class Catalogue
{
    /**
     * @param  list<string>  $words
     * @param  list<array{SearchHit, list<?string>}>  $records  each record as a hit, with the texts besides its name it is found by
     */
    public static function page(array $words, array $records, int $offset, int $limit): SearchPage
    {
        $hits = [];
        foreach ($records as [$record, $texts]) {
            $named = SearchWords::found($words, [$record->name]);
            if ($named || SearchWords::found($words, [$record->name, ...$texts])) {
                $hits[] = new SearchHit($record->type, $record->id, $record->name, $record->details, $named, tag: $record->tag);
            }
        }
        $collator = new Collator(app()->getLocale());
        usort($hits, static fn (SearchHit $one, SearchHit $other): int => [$other->named, (int) $collator->compare($one->name, $other->name), $one->type, $one->id] <=> [$one->named, 0, $other->type, $other->id]);

        return SearchPage::cut($hits, $offset, $limit);
    }
}
