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
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Time\Clock;
use Collator;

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
    ) {}

    /** @return array<string, mixed> */
    public function page(ListDefinition $definition, ListReader $reader, ViewState $state): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            $entries[$entry->name] = $entry;
        }
        $sortable = $this->definitions->columns();
        // A sort key the result does not offer falls back to the stored order (FR-LST-016 criterion 3).
        $asked = array_map(static fn (array $sort): ListSort => new ListSort($sort['attribute'], $sort['descending']), $state->sort);
        $known = array_filter($asked, static fn (ListSort $sort): bool => ($sortable[$sort->attribute] ?? false) && ($entries[$sort->attribute] ?? null)?->active === true);
        $fallback = count($known) !== count($asked) || count(array_unique(array_column($state->sort, 'attribute'))) !== count($asked) || count($asked) > 3;
        $sort = $fallback || $asked === [] ? $definition->sort : $asked;
        $view = new ListView(
            $reader->person,
            $sort,
            $this->rankings($sort, $entries),
            $state->past,
            $state->text === '' ? null : $state->text,
            $state->parish,
            $state->from,
            $state->until,
        );
        $total = $this->evaluation->count($definition, $view);
        $pages = max(1, (int) ceil($total / $state->size));
        // A page beyond the last shows the last (ADR-0080 item 7).
        $page = min($state->page, $pages);
        $found = $this->bookings->some($this->evaluation->page($definition, ($page - 1) * $state->size, $state->size, $view));
        $shown = [];
        $omitted = [];
        foreach ($definition->columns as $column) {
            $entry = $entries[$column->attribute] ?? null;
            if ($entry === null || ! $entry->active || ! isset($sortable[$column->attribute])) {
                // A column whose attribute is deactivated or gone is left out and named (FR-LST-042 criterion 3).
                $omitted[] = $column->label ?? ($entry === null ? $column->attribute : $this->labels->of($entry));
            } else {
                $shown[] = [$column, $entry];
            }
        }
        $cells = $this->cells->of($found, array_map(static fn (array $pair): Criterion => $pair[1], $shown), $reader->account);
        $statuses = [];
        foreach ($this->catalogs->entries(CatalogKind::RentalStatus) as $status) {
            $statuses[$status->id] = $status;
        }
        $now = $this->clock->now()->getTimestamp();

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
            ], $shown),
            'omitted' => $omitted,
            'sort' => array_map(static fn (ListSort $level): array => ['attribute' => $level->attribute, 'descending' => $level->descending], $sort),
            'stored' => array_map(static fn (ListSort $level): array => ['attribute' => $level->attribute, 'descending' => $level->descending], $definition->sort),
            'fallback' => $fallback,
            'view' => ['past' => $state->past, 'q' => $state->text, 'parish' => $state->parish, 'from' => $state->from, 'until' => $state->until],
            'parishes' => $this->choices->of(isset($entries['parishes']) ? [$entries['parishes']] : [])['parish'] ?? [],
            'bookings' => array_map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'kind' => $booking->kind->value,
                'status' => $booking->status?->value,
                'rentalStatus' => isset($statuses[$booking->rentalStatus ?? 0])
                    ? ['key' => $statuses[$booking->rentalStatus ?? 0]->key, 'name' => $this->names->of($statuses[$booking->rentalStatus ?? 0])]
                    : null,
                'past' => $booking->endsAt->getTimestamp() < $now,
                'cancelled' => $booking->status === EventStatus::Cancelled,
                'cells' => $cells[$booking->id] ?? [],
            ], $found),
        ];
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
        $collator = new Collator(app()->getLocale());
        $rankings = [];
        foreach ($sort as $level) {
            $entry = $entries[$level->attribute] ?? null;
            $set = $entry === null ? null : SearchChoices::set($entry);
            if ($entry === null || $set === null || $entry->values !== null) {
                continue;
            }
            $labels = [];
            foreach ($this->choices->of([$entry])[$set] ?? [] as $choice) {
                if (is_int($choice['value'])) {
                    $labels[$choice['value']] = $choice['label'];
                }
            }
            uasort($labels, static fn (string $one, string $other): int => (int) $collator->compare($one, $other));
            $rankings[$level->attribute] = array_keys($labels);
        }

        return $rankings;
    }

    private static function width(Criterion $entry): string
    {
        return match ($entry->type) {
            CriterionType::Text => $entry->name === 'short_title' ? 'medium' : 'wide',
            CriterionType::DateTime, CriterionType::ReferenceList => 'medium',
            default => 'narrow',
        };
    }
}
