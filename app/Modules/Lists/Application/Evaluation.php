<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\EventStatus;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The one evaluation (ADR-0077 item 10, ADR-0080 items 3 to 6): a definition is checked, compiled,
 * narrowed and ordered as its reader asks, and handed to Scheduling, for a count and for a page
 * alike. Nothing is kept between two calls.
 */
final readonly class Evaluation implements ListEvaluation
{
    /** "Not ended": the end is today or later, as the built-in lists say it. */
    private const string SINCE = 'today-1';

    public function __construct(private ListDefinitions $definitions, private DefinitionCompiler $compiler, private BookingSearch $search, private AttributeValues $values) {}

    public function count(ListDefinition $definition, ?ListView $view = null): int
    {
        return $this->search->count($this->query($definition, $view ?? new ListView));
    }

    public function page(ListDefinition $definition, int $offset, int $limit, ?ListView $view = null): array
    {
        return $this->search->page($this->query($definition, $view ?? new ListView), $offset, $limit);
    }

    public function statistic(ListDefinition $definition, string $attribute, ?ListView $view = null): array
    {
        return $this->values->tally($this->query($definition, $view ?? new ListView), $attribute);
    }

    public function values(string $attribute, array $bookings): array
    {
        return $this->values->of($attribute, $bookings);
    }

    private function query(ListDefinition $definition, ListView $view): BookingQuery
    {
        $asked = $this->compiled($definition, $view->reader);
        $narrowing = self::narrowing($view);
        $condition = $narrowing === [] ? $asked->condition : BookingCondition::all($asked->condition, $this->compiled(new ListDefinition($definition->kinds, $narrowing), null)->condition);

        return new BookingQuery($definition->kinds, $condition, array_map(
            fn (ListSort $sort) => $this->compiler->order($sort, $view->rankings),
            $view->sort === [] ? $definition->sort : $view->sort,
        ));
    }

    private function compiled(ListDefinition $definition, ?int $reader): BookingQuery
    {
        $problems = $this->definitions->problems($definition);
        if ($problems !== []) {
            $first = $problems[0];
            $where = $first->row === null ? 'the definition' : "row {$first->row}";

            throw new InvalidArgumentException("The list definition cannot be evaluated: {$first->fault->value} in {$where}.");
        }

        return $this->compiler->compile(new ListDefinition($definition->kinds, array_map(
            static fn (ListCriterion $criterion): ListCriterion => self::read($criterion, $reader),
            $definition->criteria,
        )));
    }

    /**
     * What a view narrows its list to, as criteria that every booking must meet (ADR-0080 item 6).
     *
     * @return list<ListCriterion>
     */
    private static function narrowing(ListView $view): array
    {
        $rows = [];
        if (! $view->past) {
            $rows[] = new ListCriterion('end', Operator::After, [self::SINCE]);
        }
        if ($view->text !== null && DefinitionRules::words($view->text) !== []) {
            $rows[] = new ListCriterion('full_text', Operator::Contains, [$view->text]);
        }
        if ($view->parish !== null) {
            $rows[] = new ListCriterion('parishes', Operator::ContainsAnyOf, [$view->parish]);
        }
        if ($view->from !== null && $view->until !== null) {
            $rows[] = new ListCriterion('start', Operator::Between, [$view->from, $view->until]);
        } elseif ($view->from !== null) {
            $rows[] = new ListCriterion('start', Operator::After, [self::moved($view->from, '-1 day')]);
        } elseif ($view->until !== null) {
            $rows[] = new ListCriterion('start', Operator::Before, [self::moved($view->until, '+1 day')]);
        }

        if ($view->occupied !== null) {
            // The minute after the start of the first day, and the start of the day after the last.
            [$first, $last] = $view->occupied;
            $rows[] = new ListCriterion('start', Operator::Before, [self::moved($last, '+1 day').'T00:00']);
            $rows[] = new ListCriterion('end', Operator::After, ["{$first}T00:00"]);
        }
        if (! $view->cancelled) {
            $rows[] = new ListCriterion('status', Operator::IsNoneOf, [EventStatus::Cancelled->value]);
        }

        return $rows;
    }

    /** A calendar day moved by whole days; what is no day stays as it is and is refused by the rules. */
    private static function moved(string $day, string $by): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return $date === false ? $day : $date->modify($by)->format('Y-m-d');
    }

    /**
     * The row as its reader meets it: "me" becomes the reader, and without a reader a person no
     * booking names (ADR-0079 item 4).
     */
    private static function read(ListCriterion $criterion, ?int $reader): ListCriterion
    {
        // Only a criterion that takes a person passes the checks with this value.
        $values = array_map(static fn (int|string $value): int|string => $value === ListCriterion::READER ? ($reader ?? 0) : $value, $criterion->values);

        return new ListCriterion($criterion->attribute, $criterion->operator, array_values(array_unique($values)), $criterion->linkage, $criterion->role);
    }
}
