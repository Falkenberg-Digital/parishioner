<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CriterionLabels;
use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\ColourPalette;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;

/**
 * The colour rule of a result (FR-LST-017, ADR-0080 item 11): each booking takes the colour of its
 * value for the attribute the definition names: the colour the tenant assigned to the value or, for
 * an automatic value, the next free colour in the order bookings are ordered by it (ADR-0088 item 2).
 * A booking without a value takes the neutral token. The label of the value goes with every colour, so that colour never stands alone.
 *
 * @phpstan-type Colour array{token: int, label: string}
 */
final readonly class ListColours
{
    /** The tenant's default assignment ships as the colour by booking kind. */
    private const string DEFAULT = 'booking_kind';

    /** The attribute whose values colour, where the rule is not about its own: a series colours by the position in it. */
    public const array VALUES = ['series' => 'occurrence_position'];

    /** The attributes whose values are read with the gravest first, which colours the booking. */
    /** The rule a reader may choose beside the attributes: every series in its own colour (ADR-0081 item 4). */
    public const string SERIES_MEMBER = 'series_member';

    private const array GRAVEST_FIRST = ['room_conflict', 'equipment_conflict'];

    public function __construct(private ListEvaluation $evaluation, private ListValues $values, private CriterionLabels $labels, private ColourAssignments $assignments) {}

    /**
     * @param  array<string, Criterion>  $entries  the criteria catalog by name
     * @param  list<int>  $bookings  the bookings of the page
     * @param  callable(): list<int>  $durations  the lengths in the whole result, in minutes
     * @param  string  $chosen  the rule the reader chose in place of the one of the list; empty for none
     * @return ?array{attribute: string, label: string, rows: array<int, Colour>, legend: list<Colour>} null when the tenant no longer offers the attribute
     */
    public function of(ListDefinition $definition, array $entries, array $bookings, callable $durations, string $chosen = ''): ?array
    {
        $named = $chosen === '' ? $definition->colour : $chosen;
        $rule = $named === ListDefinition::DEFAULT_COLOUR ? self::DEFAULT : $named;
        // Every series in its own colour is the attribute Series coloured by its own values.
        $entry = $entries[$rule === self::SERIES_MEMBER ? 'series' : $rule] ?? null;
        $valued = $rule === self::SERIES_MEMBER ? $entry : $entries[self::VALUES[$rule] ?? $rule] ?? null;
        if ($entry === null || $valued === null || ! $entry->active) {
            return null;
        }
        $found = $this->evaluation->values($valued->name, $bookings);
        $labels = $this->values->ordered($valued);
        if ($valued->name === 'duration') {
            // A length has no set to choose from: the lengths of the result are its values.
            foreach ($durations() as $minutes) {
                $labels[$minutes] = sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
            }
        }
        $positions = array_flip(array_keys($labels));
        $tokens = ColourPalette::tokens(array_keys($labels), $this->assignments->of($valued->name));
        $none = ['token' => 0, 'label' => self::word('lists.colour.none')];
        $rows = [];
        $legend = [];
        foreach ($bookings as $booking) {
            // Of several values the first in the order colours the booking.
            $values = in_array($valued->name, self::GRAVEST_FIRST, true) ? array_slice($found[$booking] ?? [], 0, 1) : $found[$booking] ?? [];
            $known = array_intersect_key($positions, array_flip($values));
            if ($known === []) {
                $rows[$booking] = $none;

                continue;
            }
            $position = min($known);
            $value = array_search($position, $known, true);
            $rows[$booking] = $legend[$position] = ['token' => $tokens[$value], 'label' => $labels[$value]];
        }
        ksort($legend);

        return [
            'attribute' => $rule,
            'label' => $rule === self::SERIES_MEMBER ? self::word('lists.colour.series_member') : $this->labels->of($entry),
            'rows' => $rows,
            'legend' => [...array_values($legend), ...in_array($none, $rows, true) ? [$none] : []],
        ];
    }

    /**
     * The colour of each booking kind, in the order of the kinds (FR-CAL-008, ADR-0088 item 2).
     *
     * @param  array<string, Criterion>  $entries  the criteria catalog by name
     * @return array<int|string, int>
     */
    public function bookingKinds(array $entries): array
    {
        $entry = $entries[ColourPalette::BOOKING_KIND] ?? null;

        return ColourPalette::tokens($entry === null ? [] : array_keys($this->values->ordered($entry)), $this->assignments->of(ColourPalette::BOOKING_KIND));
    }

    /**
     * The colour of each kind of calendar day entry: the assigned one or the next that neither
     * another kind nor a booking kind shows (FR-CAL-009, ADR-0088 item 3).
     *
     * @param  array<string, Criterion>  $entries  the criteria catalog by name
     * @param  list<string>  $kinds  the kinds in their order
     * @return array<int|string, int>
     */
    public function dayKinds(array $entries, array $kinds): array
    {
        return ColourPalette::tokens($kinds, $this->assignments->of(ColourPalette::CALENDAR_DAY), array_values($this->bookingKinds($entries)));
    }

    private static function word(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
