<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Adapters\Http\ResourceNames;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchSource;

/**
 * The buildings, rooms and pieces of equipment a quick search finds: by their names as the reader
 * sees them, a building also by its site, a room by its code. Every signed-in reader chooses among
 * all of them when booking, so all of them are found.
 */
final readonly class ResourceSource implements SearchSource
{
    public const string KIND = 'resources';

    public function __construct(private ResourceNames $resources) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage
    {
        $records = [];
        $buildings = [];
        foreach ($this->resources->buildings() as $building) {
            $buildings[$building->id] = $building->name;
            $records[] = [new SearchHit('building', $building->id, $building->name, $building->site === '' ? [] : [$building->site]), [$building->site]];
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->name;
            $records[] = [new SearchHit('room', $room->id, $room->name, [$room->shortCode, ...(isset($buildings[$room->buildingId]) ? [$buildings[$room->buildingId]] : [])]), [$room->shortCode]];
        }
        foreach ($this->resources->equipment() as $piece) {
            $records[] = [new SearchHit('equipment', $piece->id, $piece->name, $piece->roomId !== null && isset($rooms[$piece->roomId]) ? [$rooms[$piece->roomId]] : []), []];
        }

        return Catalogue::page($question->words, $records, $offset, $limit);
    }

    public function facets(SearchQuestion $question): array
    {
        return [];
    }
}
