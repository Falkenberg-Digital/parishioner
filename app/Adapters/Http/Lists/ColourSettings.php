<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CriterionLabels;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\ColourPalette;
use App\Modules\Lists\Contracts\ColourProblem;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\ListDefinitions;

/**
 * What the administration of colours offers (ADR-0088 item 5): the booking kinds, the kinds of
 * calendar day entry and the colour-rule attributes the tenant offers, each with its values in their
 * order, the colour each shows and the colour assigned to it. An attribute that takes typed values
 * (the duration) has no values to assign and is not offered.
 *
 * @phpstan-type Value array{value: int|string, label: string, token: int, assigned: ?int}
 */
final readonly class ColourSettings
{
    /** The attributes whose values are typed rather than chosen. */
    private const array TYPED = ['duration'];

    public function __construct(
        private CriteriaCatalog $catalog,
        private ListDefinitions $definitions,
        private CriterionLabels $labels,
        private ListValues $values,
        private ListColours $colours,
        private ColourAssignments $assignments,
    ) {}

    /** @return list<array{name: string, label: string}> the attributes, booking kinds and calendar days first */
    public function attributes(): array
    {
        $entries = $this->entries();
        $attributes = [
            ColourPalette::BOOKING_KIND => ['name' => ColourPalette::BOOKING_KIND, 'label' => isset($entries[ColourPalette::BOOKING_KIND]) ? $this->labels->of($entries[ColourPalette::BOOKING_KIND]) : ColourPalette::BOOKING_KIND],
            ColourPalette::CALENDAR_DAY => ['name' => ColourPalette::CALENDAR_DAY, 'label' => self::word('admin.colours.calendar_day')],
        ];
        foreach ($this->definitions->colours() as $rule) {
            $entry = $entries[$rule] ?? null;
            $valued = ListColours::VALUES[$rule] ?? $rule;
            if ($entry === null || ! $entry->active || in_array($valued, self::TYPED, true) || isset($attributes[$valued]) || ! isset($entries[$valued])) {
                continue;
            }
            $attributes[$valued] = ['name' => $valued, 'label' => $this->labels->of($entry)];
        }

        return array_values($attributes);
    }

    /** @return ?list<Value> the values of an offered attribute, null for one not offered */
    public function values(string $attribute): ?array
    {
        if (! in_array($attribute, array_column($this->attributes(), 'name'), true)) {
            return null;
        }
        $entries = $this->entries();
        $labels = $this->labelsOf($attribute, $entries);
        $tokens = match ($attribute) {
            ColourPalette::BOOKING_KIND => $this->colours->bookingKinds($entries),
            ColourPalette::CALENDAR_DAY => $this->colours->dayKinds($entries, array_map(strval(...), array_keys($labels))),
            default => ColourPalette::tokens(array_keys($labels), $this->assignments->of($attribute)),
        };
        $assigned = $this->assignments->of($attribute);
        $values = [];
        foreach ($labels as $value => $label) {
            $values[] = ['value' => $value, 'label' => $label, 'token' => $tokens[$value] ?? 0, 'assigned' => $assigned[$value] ?? null];
        }

        return $values;
    }

    /**
     * Saves the colours of an offered attribute; a value without one becomes automatic.
     *
     * @param  array<int|string, int>  $tokens  the assigned colours by value, each a value of the attribute
     */
    public function assign(string $attribute, array $tokens): ?ColourProblem
    {
        $forbidden = match ($attribute) {
            // Day entries never look like bookings, in either direction (ADR-0088 item 3).
            ColourPalette::CALENDAR_DAY => array_values($this->colours->bookingKinds($this->entries())),
            ColourPalette::BOOKING_KIND => array_values($this->assignments->of(ColourPalette::CALENDAR_DAY)),
            default => [],
        };
        $problem = $this->assignments->assign($attribute, $tokens, $forbidden);

        return $problem === ColourProblem::BookingKind && $attribute === ColourPalette::BOOKING_KIND ? ColourProblem::CalendarDay : $problem;
    }

    /**
     * @param  array<string, Criterion>  $entries
     * @return array<int|string, string>
     */
    private function labelsOf(string $attribute, array $entries): array
    {
        if ($attribute === ColourPalette::CALENDAR_DAY) {
            $labels = [];
            foreach (CalendarDayKind::holidays() as $kind) {
                $labels[$kind->value] = self::word("calendar.day.{$kind->value}");
            }

            return $labels;
        }

        return isset($entries[$attribute]) ? $this->values->ordered($entries[$attribute]) : [];
    }

    /** @return array<string, Criterion> */
    private function entries(): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            $entries[$entry->name] = $entry;
        }

        return $entries;
    }

    private static function word(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
