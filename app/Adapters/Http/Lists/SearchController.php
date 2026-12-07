<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\CriterionLabels;
use App\Adapters\Http\ResourceNames;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ad-hoc search (FR-SRC-004 to FR-SRC-008, FR-SRC-015 to FR-SRC-022, ADR-0078): one page whose
 * address is the search. The rows of the address become a list definition, which is checked against
 * what the tenant offers and run through the one evaluation; nothing is stored.
 */
final readonly class SearchController
{
    /** The criteria offered above the sections (FR-SRC-017, ADR-0078 item 8). */
    private const array COMMON = ['full_text', 'start', 'parishes', 'rooms', 'status', 'involved_persons'];

    public function __construct(
        private CriteriaCatalog $catalog,
        private ListDefinitions $definitions,
        private ListEvaluation $evaluation,
        private Bookings $bookings,
        private CriterionLabels $labels,
        private SearchChoices $choices,
        private ResourceNames $resources,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
    ) {}

    public function index(Request $request): Response
    {
        $state = SearchState::read($request->query());
        $offered = array_values(array_filter($this->catalog->entries(), static fn (Criterion $entry): bool => $entry->active));
        $entries = [];
        foreach ($offered as $entry) {
            $entries[$entry->name] = $entry;
        }
        [$definition, $problems] = $this->definition($state, $entries);
        if ($definition !== null && $problems === []) {
            $problems = $this->definitions->problemsOfSearching($definition);
        }
        $sections = [];
        foreach ($offered as $entry) {
            $sections[$entry->section] = true;
        }

        return Inertia::render('search/Search', [
            'criteria' => array_map(fn (Criterion $entry): array => [
                'name' => $entry->name,
                'label' => $this->labels->of($entry),
                'section' => $entry->section,
                'type' => $entry->type->value,
                'operators' => array_map(static fn (Operator $operator): string => $operator->value, $entry->operators),
                'kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, $entry->kinds),
                'choices' => SearchChoices::set($entry),
            ], $offered),
            'sections' => array_keys($sections),
            'common' => array_values(array_intersect(self::COMMON, array_keys($entries))),
            'choices' => $this->choices->of($offered),
            'search' => ['kinds' => $state->kinds, 'rows' => $state->rows, 'page' => $state->page, 'size' => $state->size],
            'sizes' => SearchState::SIZES,
            'problems' => array_map(static fn (DefinitionProblem $problem): array => ['row' => $problem->row, 'fault' => $problem->fault->value], $problems),
            // Without a row a search returns nothing and says so (FR-SRC-004 criterion 4).
            'result' => $definition === null || $problems !== [] || $state->rows === [] ? null : $this->result($definition, $state),
        ]);
    }

    /**
     * The definition the address names, or the problems that keep it from being one.
     *
     * @param  array<string, Criterion>  $entries  what the tenant offers, by name
     * @return array{?ListDefinition, list<DefinitionProblem>}
     */
    private function definition(SearchState $state, array $entries): array
    {
        $problems = [];
        $kinds = [];
        foreach ($state->kinds as $name) {
            $kind = BookingKind::tryFrom($name);
            if ($kind === null) {
                $problems[] = new DefinitionProblem(null, DefinitionFault::UnknownKind);
            } else {
                $kinds[] = $kind;
            }
        }
        $criteria = [];
        foreach ($state->rows as $position => $row) {
            $criterion = self::criterion($row, $entries[$row['a']] ?? null);
            if ($criterion instanceof DefinitionFault) {
                $problems[] = new DefinitionProblem($position, $criterion);
            } else {
                $criteria[] = $criterion;
            }
        }

        return [$problems === [] ? new ListDefinition($kinds, $criteria) : null, $problems];
    }

    /**
     * One row of the address as a criterion, or why it cannot be one.
     *
     * @param  array{a: string, o: string, l: string, v: list<string>, r: ?string}  $row
     */
    private static function criterion(array $row, ?Criterion $entry): ListCriterion|DefinitionFault
    {
        $operator = Operator::tryFrom($row['o']);
        $role = $row['r'];
        if ($entry === null) {
            return DefinitionFault::UnknownAttribute;
        }
        if ($operator === null) {
            return DefinitionFault::Operator;
        }
        // An ad-hoc search links its rows by "and" and "or" only (ADR-0078 item 3).
        if (! in_array($row['l'], [Linkage::And->value, Linkage::Or->value], true)) {
            return DefinitionFault::UnknownLinkage;
        }
        if ($role !== null && (! ctype_digit($role) || strlen($role) > 9)) {
            return DefinitionFault::Role;
        }

        return new ListCriterion($row['a'], $operator, self::values($entry, $row['v']), Linkage::from($row['l']), $role === null ? null : (int) $role);
    }

    /**
     * The values of a row as their attribute takes them: numbers where it takes numbers or
     * identifiers. A text that is no number stays a text, which the rules then refuse.
     *
     * @param  list<string>  $values
     * @return list<int|string>
     */
    private static function values(Criterion $entry, array $values): array
    {
        $numbers = match ($entry->type) {
            CriterionType::Duration, CriterionType::Number, CriterionType::Reference, CriterionType::ReferenceList => true,
            CriterionType::Enumeration => $entry->values === null || is_int($entry->values[0] ?? null),
            default => false,
        };

        return array_map(static fn (string $value): int|string => $numbers && ctype_digit($value) && strlen($value) < 10 ? (int) $value : $value, $values);
    }

    /**
     * One page of the bookings found, with their number (FR-SRC-008, ADR-0078 item 10).
     *
     * @return array{total: int, pages: int, bookings: list<array<string, mixed>>}
     */
    private function result(ListDefinition $definition, SearchState $state): array
    {
        $total = $this->evaluation->count($definition);
        $found = $this->bookings->some($this->evaluation->page($definition, ($state->page - 1) * $state->size, $state->size));
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->shortCode;
        }
        $statuses = [];
        foreach ($this->catalogs->entries(CatalogKind::RentalStatus) as $status) {
            $statuses[$status->id] = $status;
        }

        return [
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $state->size)),
            'bookings' => array_map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'kind' => $booking->kind->value,
                'title' => $booking->title,
                'start' => $booking->startsAt->getTimestamp(),
                'end' => $booking->endsAt->getTimestamp(),
                'status' => $booking->status?->value,
                'rentalStatus' => isset($statuses[$booking->rentalStatus ?? 0])
                    ? ['key' => $statuses[$booking->rentalStatus ?? 0]->key, 'name' => $this->names->of($statuses[$booking->rentalStatus ?? 0])]
                    : null,
                'rooms' => array_values(array_filter(array_map(static fn (int $id): string => $rooms[$id] ?? '', $booking->rooms), static fn (string $code): bool => $code !== '')),
            ], $found),
        ];
    }
}
