<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\SavedList;
use InvalidArgumentException;

/**
 * The hit count of a saved list as the catalogue and the traffic lights show it (ADR-0079 item 7,
 * ADR-0083 item 5): the one evaluation for its reader, without what has ended.
 */
final readonly class ListCounts
{
    public function __construct(private ListEvaluation $evaluation) {}

    /** The hits of the list, or null for a definition that cannot be read or no longer holds. */
    public function of(SavedList $list, ListReader $reader): ?int
    {
        if ($list->definition === null) {
            return null;
        }
        try {
            return $this->evaluation->count($list->definition, new ListView($reader->person, past: false));
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
