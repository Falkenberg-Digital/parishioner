<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CriterionLabels;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * The rows of criteria as a page edits them (ADR-0078 items 2 and 6, ADR-0079 item 10): what the
 * form offers, and the way between the rows of an address or a form and a list definition. The
 * ad-hoc search and the editor of a saved list share it.
 *
 * @phpstan-import-type Row from SearchState
 */
final readonly class CriteriaForm
{
    /** The criteria offered above the sections (FR-SRC-017, ADR-0078 item 8). */
    private const array COMMON = ['full_text', 'start', 'parishes', 'rooms', 'status', 'involved_persons'];

    public function __construct(private CriteriaCatalog $catalog, private CriterionLabels $labels, private SearchChoices $choices) {}

    /**
     * The entries a row may name, by name: what the tenant offers and, for a stored definition, the
     * deactivated entries it already uses (FR-SRC-013).
     *
     * @param  list<string>  $used
     * @return array<string, Criterion>
     */
    public function entries(array $used = []): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            if ($entry->active || in_array($entry->name, $used, true)) {
                $entries[$entry->name] = $entry;
            }
        }

        return $entries;
    }

    /**
     * What the form shows: the entries with their labels, the sections, the common criteria and
     * what the values are chosen from.
     *
     * @param  array<string, Criterion>  $entries
     * @return array{criteria: list<array<string, mixed>>, sections: list<string>, common: list<string>, choices: array<string, list<array{value: int|string, label: string}>>}
     */
    public function props(array $entries): array
    {
        $offered = array_values($entries);
        $sections = [];
        foreach ($offered as $entry) {
            $sections[$entry->section] = true;
        }

        return [
            'criteria' => array_map(fn (Criterion $entry): array => [
                'name' => $entry->name,
                'label' => $this->labels->of($entry),
                'section' => $entry->section,
                'type' => $entry->type->value,
                'operators' => array_map(static fn (Operator $operator): string => $operator->value, $entry->operators),
                'kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, $entry->kinds),
                'choices' => SearchChoices::set($entry),
                'active' => $entry->active,
            ], $offered),
            'sections' => array_keys($sections),
            'common' => array_values(array_intersect(self::COMMON, array_keys($entries))),
            'choices' => $this->choices->of($offered),
        ];
    }

    /**
     * The definition the kinds and rows name, or the problems that keep them from being one.
     *
     * @param  list<string>  $kinds
     * @param  list<Row>  $rows
     * @param  array<string, Criterion>  $entries
     * @param  list<Linkage>  $linkages  the linkages a row may have
     * @return array{?ListDefinition, list<DefinitionProblem>}
     */
    public static function definition(array $kinds, array $rows, array $entries, array $linkages): array
    {
        $problems = [];
        $named = [];
        foreach ($kinds as $name) {
            $kind = BookingKind::tryFrom($name);
            if ($kind === null) {
                $problems[] = new DefinitionProblem(null, DefinitionFault::UnknownKind);
            } else {
                $named[] = $kind;
            }
        }
        $criteria = [];
        foreach ($rows as $position => $row) {
            $criterion = self::criterion($row, $entries[$row['a']] ?? null, $linkages);
            if ($criterion instanceof DefinitionFault) {
                $problems[] = new DefinitionProblem($position, $criterion);
            } else {
                $criteria[] = $criterion;
            }
        }

        return [$problems === [] ? new ListDefinition($named, $criteria) : null, $problems];
    }

    /**
     * A definition as the rows of a form.
     *
     * @return array{kinds: list<string>, rows: list<Row>}
     */
    public static function rows(ListDefinition $definition): array
    {
        return [
            'kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, $definition->kinds),
            'rows' => array_map(static fn (ListCriterion $criterion): array => [
                'a' => $criterion->attribute,
                'o' => $criterion->operator->value,
                'l' => $criterion->linkage->value,
                'v' => array_map(strval(...), $criterion->values),
                'r' => $criterion->role === null ? null : (string) $criterion->role,
            ], $definition->criteria),
        ];
    }

    /**
     * One row as a criterion, or why it cannot be one.
     *
     * @param  Row  $row
     * @param  list<Linkage>  $linkages
     */
    private static function criterion(array $row, ?Criterion $entry, array $linkages): ListCriterion|DefinitionFault
    {
        $operator = Operator::tryFrom($row['o']);
        $linkage = Linkage::tryFrom($row['l']);
        $role = $row['r'];
        if ($entry === null) {
            return DefinitionFault::UnknownAttribute;
        }
        if ($operator === null) {
            return DefinitionFault::Operator;
        }
        if ($linkage === null || ! in_array($linkage, $linkages, true)) {
            return DefinitionFault::UnknownLinkage;
        }
        if ($role !== null && (! ctype_digit($role) || strlen($role) > 9)) {
            return DefinitionFault::Role;
        }

        return new ListCriterion($row['a'], $operator, self::values($entry, $row['v']), $linkage, $role === null ? null : (int) $role);
    }

    /**
     * The values of a row as their attribute takes them: numbers where it takes numbers or
     * identifiers. A text that is no number stays a text, which the rules then judge.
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
}
