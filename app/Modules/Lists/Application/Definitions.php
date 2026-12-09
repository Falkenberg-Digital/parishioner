<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\DefinitionDocument;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * List definitions as documents and their rules (ADR-0077 items 1, 2 and 5): the objects of the
 * contract on one side, the plain rules of the domain on the other.
 *
 * @phpstan-import-type Definition from DefinitionDocument
 * @phpstan-import-type Attribute from DefinitionRules
 * @phpstan-import-type Presentation from PresentationRules
 */
final readonly class Definitions implements ListDefinitions
{
    public function __construct(private CriteriaCatalog $catalog, private LocalTime $time) {}

    public function write(ListDefinition $definition): string
    {
        return DefinitionDocument::encode(self::plain($definition), self::shown($definition));
    }

    public function read(string $document): ?ListDefinition
    {
        $definition = DefinitionDocument::decode($document);
        if ($definition === null) {
            return null;
        }
        $kinds = [];
        foreach ($definition['kinds'] as $name) {
            $kind = BookingKind::tryFrom($name);
            if ($kind === null) {
                return null;
            }
            $kinds[] = $kind;
        }
        $criteria = [];
        foreach ($definition['criteria'] as $row) {
            $operator = Operator::tryFrom($row['operator']);
            $linkage = Linkage::tryFrom($row['linkage']);
            if ($operator === null || $linkage === null) {
                return null;
            }
            $criteria[] = new ListCriterion($row['attribute'], $operator, $row['values'], $linkage, $row['role']);
        }

        $shown = $definition['presentation'];
        if ($shown === null) {
            return new ListDefinition($kinds, $criteria);
        }

        return new ListDefinition(
            $kinds,
            $criteria,
            array_map(static fn (array $column): ListColumn => new ListColumn($column['attribute'], $column['label'], $column['width']), $shown['columns']),
            // A direction the platform does not know reads as ascending; the rules name it when the document is judged.
            array_map(static fn (array $sort): ListSort => new ListSort($sort['attribute'], $sort['direction'] === 'desc'), $shown['sort']),
            $shown['colour'],
        );
    }

    public function problems(ListDefinition $definition): array
    {
        $attributes = [];
        foreach (CriteriaDefaults::shipped($this->catalog->modules()) as $name => $attribute) {
            $attributes[$name] = [
                'type' => $attribute['type'],
                'operators' => $attribute['operators'] ?? self::names(CriterionType::from($attribute['type'])->operators()),
                'kinds' => $attribute['kinds'],
            ];
        }

        return $this->judged($definition, $attributes, DefinitionRules::ANY_KIND, null);
    }

    public function problemsOfSearching(ListDefinition $definition): array
    {
        return $this->judged($definition, $this->offered(), DefinitionRules::ONE_KIND, null);
    }

    public function problemsOfSaving(ListDefinition $definition): array
    {
        $offered = $this->offered();

        return $this->judged($definition, $offered, DefinitionRules::EVERY_KIND, array_keys($offered));
    }

    public function columns(): array
    {
        $columns = [];
        $modules = $this->catalog->modules();
        foreach (PresentationRules::columns() as $attribute) {
            // The column of an optional module exists only with it (ADR-0104 item 3).
            $module = CriteriaDefaults::module($attribute);
            if ($module === null || in_array($module, $modules, true)) {
                $columns[$attribute] = PresentationRules::order($attribute) !== null;
            }
        }

        return $columns;
    }

    public function colours(): array
    {
        return PresentationRules::COLOURS;
    }

    /**
     * What the tenant offers: its active entries with the operators and kinds it kept.
     *
     * @return array<string, Attribute>
     */
    private function offered(): array
    {
        $attributes = [];
        foreach ($this->catalog->entries() as $entry) {
            if ($entry->active) {
                $attributes[$entry->name] = ['type' => $entry->type->value, 'operators' => self::names($entry->operators), 'kinds' => self::kinds($entry)];
            }
        }

        return $attributes;
    }

    /**
     * @param  array<string, Attribute>  $attributes
     * @param  ?list<string>  $columns  the attributes a column may name; null for a stored definition, whose columns are judged when it is shown (ADR-0080 item 2)
     * @return list<DefinitionProblem>
     */
    private function judged(ListDefinition $definition, array $attributes, string $applies, ?array $columns): array
    {
        $problems = [];
        foreach (PresentationRules::problems(self::shown($definition), $columns) as $fault) {
            $problems[] = new DefinitionProblem(null, DefinitionFault::from($fault));
        }
        foreach (DefinitionRules::problems(self::plain($definition), $attributes, $applies, $this->time->today()) as [$row, $fault]) {
            $problems[] = new DefinitionProblem($row, DefinitionFault::from($fault));
        }

        return $problems;
    }

    /** @return Definition */
    private static function plain(ListDefinition $definition): array
    {
        $criteria = [];
        foreach ($definition->criteria as $criterion) {
            $criteria[] = ['attribute' => $criterion->attribute, 'operator' => $criterion->operator->value, 'values' => $criterion->values, 'linkage' => $criterion->linkage->value, 'role' => $criterion->role];
        }

        return ['kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, $definition->kinds), 'criteria' => $criteria];
    }

    /** @return Presentation */
    private static function shown(ListDefinition $definition): array
    {
        return [
            'columns' => array_map(static fn (ListColumn $column): array => ['attribute' => $column->attribute, 'label' => $column->label, 'width' => $column->width], $definition->columns),
            'sort' => array_map(static fn (ListSort $sort): array => ['attribute' => $sort->attribute, 'direction' => $sort->descending ? 'desc' : 'asc'], $definition->sort),
            'colour' => $definition->colour,
        ];
    }

    /**
     * @param  list<Operator>  $operators
     * @return list<string>
     */
    private static function names(array $operators): array
    {
        return array_map(static fn (Operator $operator): string => $operator->value, $operators);
    }

    /** @return list<string> */
    private static function kinds(Criterion $entry): array
    {
        return array_map(static fn (BookingKind $kind): string => $kind->value, $entry->kinds);
    }
}
