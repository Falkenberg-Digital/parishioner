<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * What makes a list definition valid (ADR-0077 item 5, FR-SRC-019, FR-SRC-020, FR-LST-010). The
 * rules read the attributes they are given: what the platform ships to judge a stored definition,
 * what the tenant offers to judge one that is about to be saved.
 *
 * @phpstan-import-type Definition from DefinitionDocument
 * @phpstan-import-type Row from DefinitionDocument
 *
 * @phpstan-type Attribute array{type: string, operators: list<string>, kinds: list<string>}
 */
final class DefinitionRules
{
    public const string NO_KIND = 'no_kind';

    public const string UNKNOWN_KIND = 'unknown_kind';

    public const string TOO_MANY_ROWS = 'too_many_rows';

    public const string UNKNOWN_ATTRIBUTE = 'unknown_attribute';

    public const string UNKNOWN_LINKAGE = 'unknown_linkage';

    public const string OPERATOR = 'operator';

    public const string VALUE_COUNT = 'value_count';

    public const string VALUE = 'value';

    public const string RANGE = 'range';

    public const string ROLE = 'role';

    public const string NOT_APPLICABLE = 'not_applicable';

    public const string ANY_KIND = 'any';

    public const string ONE_KIND = 'one';

    public const string EVERY_KIND = 'every';

    /** The value that stands for the person who reads the list (ADR-0079 item 4). */
    public const string READER = 'me';

    public const int MAX_ROWS = 50;

    public const int MAX_VALUES = 200;

    public const int MAX_TEXT = 200;

    private const array KINDS = ['event', 'rental', 'blocked_period'];

    private const array NO_VALUE = ['is_empty', 'is_not_empty', 'is_true', 'is_false'];

    private const array MANY_VALUES = ['is_one_of', 'is_none_of', 'contains_any_of', 'contains_all_of', 'contains_none_of'];

    /**
     * The problems of a definition, each with the position of its row or null for the definition as a
     * whole; none when it is valid.
     *
     * @param  Definition  $definition
     * @param  array<string, Attribute>  $attributes  the attributes that may be named, with the operators and kinds they take
     * @param  string  $applies  whether a row must apply to every kind of the definition (to be saved, OQ-032), to one of them (to be searched, FR-SRC-007) or to none
     * @param  string  $today  the local day, YYYY-MM-DD
     * @return list<array{?int, string}>
     */
    public static function problems(array $definition, array $attributes, string $applies, string $today): array
    {
        $problems = [];
        if ($definition['kinds'] === []) {
            $problems[] = [null, self::NO_KIND];
        }
        if (array_diff($definition['kinds'], self::KINDS) !== [] || count(array_unique($definition['kinds'])) !== count($definition['kinds'])) {
            $problems[] = [null, self::UNKNOWN_KIND];
        }
        if (count($definition['criteria']) > self::MAX_ROWS) {
            $problems[] = [null, self::TOO_MANY_ROWS];
        }
        foreach ($definition['criteria'] as $position => $row) {
            $problem = self::row($row, $attributes, $applies, $definition['kinds'], $today);
            if ($problem !== null) {
                $problems[] = [$position, $problem];
            }
        }

        return $problems;
    }

    /**
     * @param  Row  $row
     * @param  array<string, Attribute>  $attributes
     * @param  list<string>  $kinds  the kinds of the definition
     */
    private static function row(array $row, array $attributes, string $applies, array $kinds, string $today): ?string
    {
        $attribute = $attributes[$row['attribute']] ?? null;
        $missing = $attribute === null ? [] : array_diff($kinds, $attribute['kinds']);

        return match (true) {
            $attribute === null => self::UNKNOWN_ATTRIBUTE,
            ! in_array($row['linkage'], LinkageGroups::ALL, true) => self::UNKNOWN_LINKAGE,
            ! in_array($row['operator'], $attribute['operators'], true) => self::OPERATOR,
            $applies === self::EVERY_KIND && $missing !== [] => self::NOT_APPLICABLE,
            $applies === self::ONE_KIND && $kinds !== [] && count($missing) === count($kinds) => self::NOT_APPLICABLE,
            $row['role'] !== null && ($row['attribute'] !== 'role_assignment' || $row['role'] < 1) => self::ROLE,
            ! self::counts($row['operator'], count($row['values'])) => self::VALUE_COUNT,
            default => self::values($row['attribute'], $attribute['type'], $row['operator'], $row['values'], $today),
        };
    }

    private static function counts(string $operator, int $values): bool
    {
        return match (true) {
            in_array($operator, self::NO_VALUE, true) => $values === 0,
            in_array($operator, self::MANY_VALUES, true) => $values >= 1 && $values <= self::MAX_VALUES,
            $operator === 'between' => $values === 2,
            default => $values === 1,
        };
    }

    /** @param list<int|string> $values */
    private static function values(string $attribute, string $type, string $operator, array $values, string $today): ?string
    {
        foreach ($values as $value) {
            if (! self::accepts($attribute, $type, $value, $today)) {
                return self::VALUE;
            }
        }
        if ($operator !== 'between') {
            return null;
        }
        [$from, $until] = [$values[0] ?? 0, $values[1] ?? 0];
        if ($type === 'date' || $type === 'datetime') {
            return (DateValue::span($from, $today)[0] ?? '') <= (DateValue::span($until, $today)[1] ?? '') ? null : self::RANGE;
        }

        return $from <= $until ? null : self::RANGE;
    }

    private static function accepts(string $attribute, string $type, int|string $value, string $today): bool
    {
        return match ($type) {
            'text' => is_string($value) && trim($value) !== '' && mb_strlen($value) <= self::MAX_TEXT
                && ($attribute !== 'full_text' || self::words($value) !== []),
            'date' => DateValue::resolve($value, $today) !== null && DateValue::resolve($value, $today)['time'] === null,
            'datetime' => DateValue::resolve($value, $today) !== null,
            'duration', 'number' => is_int($value) && $value >= 0,
            'enum' => CriteriaValues::of($attribute) === null ? is_int($value) && $value >= 1 : in_array($value, CriteriaValues::of($attribute), true),
            'reference', 'reference_list' => (is_int($value) && $value >= 1) || ($value === self::READER && self::namesPersons($attribute)),
            default => false,
        };
    }

    /** Whether the values of an attribute are persons, so that one of them may be the reader. */
    private static function namesPersons(string $attribute): bool
    {
        return (CriteriaDefaults::table()[$attribute]['reference'] ?? null) === 'person';
    }

    /**
     * The words of a full-text value: runs of letters and digits (OQ-049, default assumption).
     *
     * @return list<string>
     */
    public static function words(string $value): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : array_values(array_unique($words));
    }
}
