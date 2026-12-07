<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\Lists\ListNames;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\WeeklyAgenda;
use App\Modules\Scheduling\Contracts\BookingKind;
use Collator;

/**
 * Which list a calendar view shows and which it offers (FR-CAL-005, FR-CAL-006, FR-LST-022,
 * FR-LST-023, ADR-0085 item 5).
 */
final readonly class CalendarLists
{
    public function __construct(
        private SavedLists $lists,
        private ListMarks $marks,
        private ListNames $names,
        private ListDefinitions $definitions,
    ) {}

    /**
     * @param  int|string|null  $asked  the list of the address, `all`, or none
     * @param  bool  $agenda  whether the view falls back to the weekly agenda before the main list
     */
    public function shown(ListReader $reader, int|string|null $asked, bool $agenda): CalendarList
    {
        if ($asked === CalendarState::ALL) {
            return self::all(CalendarList::CHOSEN);
        }
        if (is_int($asked)) {
            $list = $this->lists->find($reader, $asked);

            return $list === null ? new CalendarList($asked, null, null, CalendarList::CHOSEN) : $this->of($list, CalendarList::CHOSEN);
        }
        if ($agenda) {
            $weekly = $this->marks->weeklyAgenda($reader);
            if ($weekly->choice === WeeklyAgenda::ALL) {
                return self::all(CalendarList::AGENDA);
            }
            $list = $weekly->list === null ? null : $this->lists->find($reader, $weekly->list);
            if ($list !== null) {
                return $this->of($list, CalendarList::AGENDA);
            }
        }
        $main = $this->marks->mainList($reader);
        $list = $main === null ? null : $this->lists->find($reader, $main);

        return $list === null ? $this->of($this->lists->fallback($reader), CalendarList::FALLBACK) : $this->of($list, CalendarList::MAIN);
    }

    /**
     * The lists the selector offers: every booking, the main list, the favourites, then every other
     * list the reader may see by name.
     *
     * @return list<array{value: string, name: string, mark: ?string}>
     */
    public function offered(ListReader $reader): array
    {
        $main = $this->marks->mainList($reader);
        $favourites = $this->marks->favourites($reader);
        $named = [];
        foreach ($this->lists->visible($reader) as $list) {
            if (! $list->archived) {
                $named[$list->id] = $this->names->of($list);
            }
        }
        $collator = new Collator(app()->getLocale());
        uasort($named, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));
        $offered = [['value' => CalendarState::ALL, 'name' => self::word('calendar.list.all'), 'mark' => null]];
        $first = [...($main !== null && isset($named[$main]) ? [$main] : []), ...array_values(array_filter($favourites, static fn (int $id): bool => isset($named[$id]) && $id !== $main))];
        foreach ([...$first, ...array_diff(array_keys($named), $first)] as $id) {
            $offered[] = [
                'value' => (string) $id,
                'name' => $named[$id],
                'mark' => match (true) {
                    $id === $main => 'main',
                    in_array($id, $favourites, true) => 'favourite',
                    default => null,
                },
            ];
        }

        return $offered;
    }

    private function of(SavedList $list, string $reason): CalendarList
    {
        $definition = $list->definition;
        // A definition that no longer holds shows nothing, as on the page of the list.
        $usable = $definition !== null && $this->definitions->problems($definition) === [] ? $definition : null;

        return new CalendarList($list->id, $this->names->of($list), $usable, $reason);
    }

    private static function all(string $reason): CalendarList
    {
        return new CalendarList(CalendarState::ALL, self::word('calendar.list.all'), new ListDefinition(BookingKind::cases()), $reason);
    }

    private static function word(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
