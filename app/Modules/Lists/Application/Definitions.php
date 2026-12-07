<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\DefinitionDocument;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * List definitions as documents and their rules (ADR-0077 items 1, 2 and 5): the objects of the
 * contract on one side, the plain rules of the domain on the other.
 *
 * @phpstan-import-type Definition from DefinitionDocument
 * @phpstan-import-type Attribute from DefinitionRules
 */
final readonly class Definitions implements ListDefinitions
{
    public function __construct(private CriteriaCatalog $catalog, private LocalTime $time) {}

    public function write(ListDefinition $definition): string
    {
        return DefinitionDocument::encode(self::plain($definition));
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

        return new ListDefinition($kinds, $criteria);
    }

    public function problems(ListDefinition $definition): array
    {
        $attributes = [];
        foreach (CriteriaDefaults::shipped() as $name => $attribute) {
            $attributes[$name] = [
                'type' => $attribute['type'],
                'operators' => $attribute['operators'] ?? self::names(CriterionType::from($attribute['type'])->operators()),
                'kinds' => $attribute['kinds'],
            ];
        }

        return $this->judged($definition, $attributes, DefinitionRules::ANY_KIND);
    }

    public function problemsOfSearching(ListDefinition $definition): array
    {
        return $this->judged($definition, $this->offered(), DefinitionRules::ONE_KIND);
    }

    public function problemsOfSaving(ListDefinition $definition): array
    {
        return $this->judged($definition, $this->offered(), DefinitionRules::EVERY_KIND);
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
     * @return list<DefinitionProblem>
     */
    private function judged(ListDefinition $definition, array $attributes, string $applies): array
    {
        $problems = [];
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
