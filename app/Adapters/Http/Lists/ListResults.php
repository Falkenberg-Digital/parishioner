<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\CriterionLabels;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use Collator;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The result view of a list or a search (FR-LST-012 to FR-LST-016, FR-LST-042 to FR-LST-049,
 * FR-SRC-011, ADR-0080): one page of what a definition finds, in its columns, narrowed and ordered
 * as the address says, through the one evaluation. Names are ranked here, in the reader's
 * language, and handed to the evaluation as identifiers (ADR-0080 item 4).
 */
final readonly class ListResults
{
    public function __construct(
        private ListEvaluation $evaluation,
        private ListDefinitions $definitions,
        private CriteriaCatalog $catalog,
        private CriterionLabels $labels,
        private SearchChoices $choices,
        private ListCells $cells,
        private Bookings $bookings,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
        private Clock $clock,
        private ListValues $values,
        private ListColours $colours,
        private Regional $regional,
    ) {}

    /**
     * @param  bool  $personal  whether the columns are the reader's own choice and not the definition's
     * @return array<string, mixed>
     */
    public function page(ListDefinition $definition, ListReader $reader, ViewState $state, bool $personal = false): array
    {
        $entries = $this->entries();
        [$view, $sort, $fallback] = $this->view($definition, $reader, $state, $entries);
        $sortable = $this->definitions->columns();
        $total = $this->evaluation->count($definition, $view);
        $pages = max(1, (int) ceil($total / $state->size));
        // A page beyond the last shows the last (ADR-0080 item 7).
        $page = min($state->page, $pages);
        $found = $this->bookings->some($this->evaluation->page($definition, ($page - 1) * $state->size, $state->size, $view));
        [$shown, $omitted] = $this->columnsOf($definition, $entries);
        $cells = $this->cells->of($found, array_map(static fn (array $pair): Criterion => $pair[1], $shown), $reader->account);
        $statuses = [];
        foreach ($this->catalogs->entries(CatalogKind::RentalStatus) as $status) {
            $statuses[$status->id] = $status;
        }
        $now = $this->clock->now()->getTimestamp();
        $ids = array_map(static fn (Booking $booking): int => $booking->id, $found);
        $rules = [ListDefinition::DEFAULT_COLOUR, ...$this->definitions->colours(), ListColours::SERIES_MEMBER];
        if ($state->colour !== '' && ! in_array($state->colour, $rules, true)) {
            // A colour rule that does not exist is invalid input (ADR-0081 item 4).
            throw new BadRequestHttpException;
        }
        $colour = $this->colours->of($definition, $entries, $ids, fn (): array => $this->durations($definition, $view), $state->colour);
        $creatable = $this->bookings->creatableKinds($reader->account);
        // Weeks and months are named where the result runs through them: ordered by the start (ADR-0080 item 9).
        $separable = $sort[0]->attribute === 'start';
        $before = $separable ? $this->separators($found, $state->separators) : [];
        $counted = null;
        foreach ($shown as [$column, $entry]) {
            if ($column->attribute === $state->statistic && ! in_array($column->attribute, ListColumn::UNCOUNTED, true)) {
                $counted = ['attribute' => $column->attribute, 'label' => $column->label ?? $this->labels->of($entry), 'rows' => $this->statistic($definition, $view, $entry)];
            }
        }

        return [
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'size' => $state->size,
            'first' => $found === [] ? 0 : ($page - 1) * $state->size + 1,
            'last' => ($page - 1) * $state->size + count($found),
            'columns' => array_map(fn (array $pair): array => [
                'attribute' => $pair[0]->attribute,
                'label' => $pair[0]->label ?? $this->labels->of($pair[1]),
                'width' => $pair[0]->width ?? self::width($pair[1]),
                'sortable' => $sortable[$pair[0]->attribute],
                'counted' => ! in_array($pair[0]->attribute, ListColumn::UNCOUNTED, true),
            ], $shown),
            'omitted' => $omitted,
            // The columns a reader may choose for themselves, and whether these are theirs (FR-LST-063).
            'choosable' => array_values(array_map(
                fn (Criterion $entry): array => ['name' => $entry->name, 'label' => $this->labels->of($entry)],
                array_filter($entries, static fn (Criterion $entry): bool => $entry->active && isset($sortable[$entry->name])),
            )),
            'personal' => $personal,
            'columnLimit' => ListColumn::MAX,
            'sort' => array_map(static fn (ListSort $level): array => ['attribute' => $level->attribute, 'descending' => $level->descending], $sort),
            'stored' => array_map(static fn (ListSort $level): array => ['attribute' => $level->attribute, 'descending' => $level->descending], $definition->sort),
            'fallback' => $fallback,
            'view' => ['past' => $state->past, 'q' => $state->text, 'parish' => $state->parish, 'from' => $state->from, 'until' => $state->until],
            'separable' => $separable,
            'colour' => $colour === null ? null : ['attribute' => $colour['attribute'], 'label' => $colour['label'], 'legend' => $colour['legend']],
            // A list keeps a colour rule the tenant no longer offers and says so (FR-LST-018 criterion 3).
            'uncoloured' => $colour === null,
            // The rules a reader may choose for the result they look at (FR-SER-016, ADR-0081 item 4).
            'colours' => [
                ['name' => ListDefinition::DEFAULT_COLOUR, 'label' => self::text('lists.colour.default')],
                ...array_map(fn (string $rule): array => ['name' => $rule, 'label' => $this->labels->of($entries[$rule])], array_values(array_filter($this->definitions->colours(), static fn (string $rule): bool => ($entries[$rule] ?? null)?->active === true))),
                ...(($entries['series'] ?? null)?->active === true ? [['name' => ListColours::SERIES_MEMBER, 'label' => self::text('lists.colour.series_member')]] : []),
            ],
            'storedColour' => $definition->colour,
            'statistic' => $counted,
            'parishes' => $this->choices->of(isset($entries['parishes']) ? [$entries['parishes']] : [])['parish'] ?? [],
            'bookings' => array_map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'title' => $booking->title,
                'kind' => $booking->kind->value,
                'status' => $booking->status?->value,
                'rentalStatus' => isset($statuses[$booking->rentalStatus ?? 0])
                    ? ['key' => $statuses[$booking->rentalStatus ?? 0]->key, 'name' => $this->names->of($statuses[$booking->rentalStatus ?? 0])]
                    : null,
                'past' => $booking->endsAt->getTimestamp() < $now,
                'cancelled' => $booking->status === EventStatus::Cancelled,
                // What a row leads to beside the booking: the availability of its resources and its series (FR-LST-058, FR-LST-059).
                'resources' => $booking->rooms !== [] || $booking->equipment !== [],
                'series' => $booking->series,
                // Who may create a booking of this kind may duplicate this one (ADR-0081 item 2).
                'duplicable' => in_array($booking->kind, $creatable, true),
                'cells' => $cells[$booking->id] ?? [],
                'colour' => $colour['rows'][$booking->id] ?? null,
                'before' => $before[$booking->id] ?? [],
            ], $found),
        ];
    }

    /** @return array<string, Criterion> the criteria catalog by name */
    public function entries(): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            $entries[$entry->name] = $entry;
        }

        return $entries;
    }

    /**
     * How the reader looks at a definition: the view, the order it uses, and whether the order
     * asked for fell back to the stored one.
     *
     * @param  array<string, Criterion>  $entries
     * @return array{ListView, list<ListSort>, bool}
     */
    public function view(ListDefinition $definition, ListReader $reader, ViewState $state, array $entries): array
    {
        $sortable = $this->definitions->columns();
        // A sort key the result does not offer falls back to the stored order (FR-LST-016 criterion 3).
        $asked = array_map(static fn (array $sort): ListSort => new ListSort($sort['attribute'], $sort['descending']), $state->sort);
        $known = array_filter($asked, static fn (ListSort $sort): bool => ($sortable[$sort->attribute] ?? false) && ($entries[$sort->attribute] ?? null)?->active === true);
        $fallback = count($known) !== count($asked) || count(array_unique(array_column($state->sort, 'attribute'))) !== count($asked) || count($asked) > 3;
        $sort = $fallback || $asked === [] ? $definition->sort : $asked;

        return [new ListView(
            $reader->person,
            $sort,
            $this->rankings($sort, $entries),
            $state->past,
            $state->text === '' ? null : $state->text,
            $state->parish,
            $state->from,
            $state->until,
        ), $sort, $fallback];
    }

    /**
     * The columns of a definition the result shows, with their criteria, and the headings of those it
     * leaves out because their attribute is deactivated or gone (FR-LST-042 criterion 3).
     *
     * @param  array<string, Criterion>  $entries
     * @return array{list<array{ListColumn, Criterion}>, list<string>}
     */
    public function columnsOf(ListDefinition $definition, array $entries): array
    {
        $sortable = $this->definitions->columns();
        $shown = [];
        $omitted = [];
        foreach ($definition->columns as $column) {
            $entry = $entries[$column->attribute] ?? null;
            if ($entry === null || ! $entry->active || ! isset($sortable[$column->attribute])) {
                $omitted[] = $column->label ?? ($entry === null ? $column->attribute : $this->labels->of($entry));
            } else {
                $shown[] = [$column, $entry];
            }
        }

        return [$shown, $omitted];
    }

    /** The heading of a column: its own label, or the name of its attribute. */
    public function heading(ListColumn $column, Criterion $entry): string
    {
        return $column->label ?? $this->labels->of($entry);
    }

    /**
     * A definition in the columns its reader chose for themselves (FR-LST-063, ADR-0080 item 13):
     * a column the definition has too keeps its heading and its width.
     *
     * @param  ?list<string>  $chosen  null without a choice
     */
    public static function inColumnsOf(ListDefinition $definition, ?array $chosen): ListDefinition
    {
        if ($chosen === null) {
            return $definition;
        }
        $stored = [];
        foreach ($definition->columns as $column) {
            $stored[$column->attribute] ??= $column;
        }

        return new ListDefinition(
            $definition->kinds,
            $definition->criteria,
            array_map(static fn (string $attribute): ListColumn => $stored[$attribute] ?? new ListColumn($attribute), $chosen),
            $definition->sort,
            $definition->colour,
        );
    }

    /**
     * The columns a search shows: the ones its address names, or the default ones.
     *
     * @param  list<string>  $attributes
     * @return ?list<ListColumn>
     */
    public static function columns(array $attributes): ?array
    {
        return $attributes === [] ? null : array_map(static fn (string $attribute): ListColumn => new ListColumn($attribute), $attributes);
    }

    /**
     * For each sort criterion on records, their identifiers in the order of their names as the
     * reader sees them.
     *
     * @param  list<ListSort>  $sort
     * @param  array<string, Criterion>  $entries
     * @return array<string, list<int>>
     */
    private function rankings(array $sort, array $entries): array
    {
        $rankings = [];
        foreach ($sort as $level) {
            $entry = $entries[$level->attribute] ?? null;
            if ($entry !== null && $entry->values === null && SearchChoices::set($entry) !== null) {
                $rankings[$level->attribute] = array_values(array_filter(array_keys($this->values->ordered($entry)), is_int(...)));
            }
        }

        return $rankings;
    }

    /**
     * The lengths of the bookings of the whole result, in minutes, shortest first.
     *
     * @return list<int>
     */
    private function durations(ListDefinition $definition, ListView $view): array
    {
        $minutes = [];
        foreach ($this->evaluation->statistic($definition, 'duration', $view) as $line) {
            if (is_int($line->value)) {
                $minutes[] = $line->value;
            }
        }
        sort($minutes);

        return $minutes;
    }

    /**
     * The rows that name a month or an ISO week, before the first booking of each on the page
     * (FR-LST-050): the month stands before the week.
     *
     * @param  list<Booking>  $bookings  in the order of the result
     * @param  list<string>  $asked  `week`, `month` or both
     * @return array<int, list<string>> by booking
     */
    private function separators(array $bookings, array $asked): array
    {
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $month = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'LLLL y');
        $rows = [];
        $last = ['month' => '', 'week' => ''];
        foreach ($bookings as $booking) {
            $start = DateTimeImmutable::createFromInterface($booking->startsAt)->setTimezone($zone);
            $now = ['month' => $start->format('Y-m'), 'week' => $start->format('o-W')];
            foreach (['month', 'week'] as $unit) {
                if (in_array($unit, $asked, true) && $now[$unit] !== $last[$unit]) {
                    $text = $unit === 'month' ? (string) $month->format($start) : __('lists.separator.week', ['week' => (int) $start->format('W'), 'year' => $start->format('o')]);
                    $rows[$booking->id][] = is_string($text) ? $text : '';
                }
            }
            $last = $now;
        }

        return $rows;
    }

    /**
     * The micro statistic of a column (FR-LST-052 to FR-LST-054): each value with its label, the
     * highest number of bookings first and then by name.
     *
     * @return list<array{cell: array{t: string, v: int|string}, bookings: int, days: int}>
     */
    private function statistic(ListDefinition $definition, ListView $view, Criterion $entry): array
    {
        $names = $this->values->ordered($entry);
        $word = static function (string $key): string {
            $text = __($key);

            return is_string($text) ? $text : $key;
        };
        $rows = array_map(static function (ListTally $line) use ($entry, $names, $word): array {
            $value = $line->value;
            $cell = match (true) {
                $value === null => ['t' => 'text', 'v' => $word('lists.statistic.none')],
                // A day is written at its noon, so that it is the same day in every zone.
                $entry->type === CriterionType::DateTime => ['t' => 'day', 'v' => (int) strtotime("{$value} 12:00:00 UTC")],
                $entry->type === CriterionType::Boolean => ['t' => 'text', 'v' => $word($value === 1 ? 'common.yes' : 'common.no')],
                $entry->type === CriterionType::Duration => ['t' => 'text', 'v' => sprintf('%d:%02d', intdiv((int) $value, 60), (int) $value % 60)],
                $names !== [] || SearchChoices::set($entry) !== null => ['t' => 'text', 'v' => $names[$value] ?? $word('lists.statistic.unknown')],
                default => ['t' => 'text', 'v' => (string) $value],
            };

            return ['cell' => $cell, 'bookings' => $line->bookings, 'days' => $line->days];
        }, $this->evaluation->statistic($definition, $entry->name, $view));
        $collator = new Collator(app()->getLocale());
        usort($rows, static fn (array $one, array $other): int => [$other['bookings'], (int) $collator->compare((string) $one['cell']['v'], (string) $other['cell']['v'])] <=> [$one['bookings'], 0]);

        return $rows;
    }

    private static function text(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }

    public static function width(Criterion $entry): string
    {
        return match ($entry->type) {
            CriterionType::Text => $entry->name === 'short_title' ? 'medium' : 'wide',
            // The absent persons by name and type (ADR-0095 item 6).
            CriterionType::Boolean => $entry->name === 'assigned_person_absent' ? 'wide' : 'narrow',
            CriterionType::DateTime, CriterionType::ReferenceList => 'medium',
            default => 'narrow',
        };
    }
}
