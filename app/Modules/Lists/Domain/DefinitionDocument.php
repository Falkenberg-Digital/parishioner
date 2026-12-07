<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * The stored form of a list definition (ADR-0077 items 1 and 2, ADR-0080 item 1): one JSON document
 * with its version, the booking kinds, the rows of criteria and how the result is shown: columns,
 * sort order and colour rule. A document written before those three existed has none of them and
 * still reads. A document of another version or another shape is refused, never guessed at.
 *
 * @phpstan-import-type Presentation from PresentationRules
 * @phpstan-import-type Column from PresentationRules
 * @phpstan-import-type Sort from PresentationRules
 *
 * @phpstan-type Row array{attribute: string, operator: string, values: list<int|string>, linkage: string, role: ?int}
 * @phpstan-type Definition array{kinds: list<string>, criteria: list<Row>}
 */
final class DefinitionDocument
{
    public const int VERSION = 1;

    private const array BARE = ['version', 'kinds', 'criteria'];

    private const array SHOWN = ['version', 'kinds', 'criteria', 'columns', 'sort', 'colour'];

    /**
     * @param  Definition  $definition
     * @param  Presentation  $presentation
     */
    public static function encode(array $definition, array $presentation): string
    {
        $criteria = [];
        foreach ($definition['criteria'] as $row) {
            $criterion = ['attribute' => $row['attribute'], 'operator' => $row['operator'], 'values' => $row['values'], 'linkage' => $row['linkage']];
            $criteria[] = $row['role'] === null ? $criterion : $criterion + ['role' => $row['role']];
        }

        $columns = array_map(static fn (array $column): array => array_filter($column, static fn (?string $value): bool => $value !== null), $presentation['columns']);

        return json_encode(
            ['version' => self::VERSION, 'kinds' => $definition['kinds'], 'criteria' => $criteria, 'columns' => $columns, 'sort' => $presentation['sort'], 'colour' => $presentation['colour']],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /** @return ?array{kinds: list<string>, criteria: list<Row>, presentation: ?Presentation} null for a document of another version or shape; no presentation for a document that holds none */
    public static function decode(string $document): ?array
    {
        $decoded = json_decode($document, true);
        if (! is_array($decoded) || ! in_array(array_keys($decoded), [self::BARE, self::SHOWN], true) || $decoded['version'] !== self::VERSION) {
            return null;
        }
        $presentation = array_key_exists('colour', $decoded) ? self::presentation($decoded['columns'], $decoded['sort'], $decoded['colour']) : null;
        if (array_key_exists('colour', $decoded) && $presentation === null) {
            return null;
        }
        $kinds = self::listOf($decoded['kinds'], is_string(...));
        $rows = self::listOf($decoded['criteria'], is_array(...));
        if ($kinds === null || $rows === null) {
            return null;
        }
        $criteria = [];
        foreach ($rows as $row) {
            $criterion = is_array($row) ? self::row($row) : null;
            if ($criterion === null) {
                return null;
            }
            $criteria[] = $criterion;
        }
        /** @var list<string> $kinds */

        return ['kinds' => $kinds, 'criteria' => $criteria, 'presentation' => $presentation];
    }

    /** @return ?Presentation */
    private static function presentation(mixed $columns, mixed $sort, mixed $colour): ?array
    {
        $columns = self::listOf($columns, is_array(...));
        $sort = self::listOf($sort, is_array(...));
        if ($columns === null || $sort === null || ! is_string($colour)) {
            return null;
        }
        $shown = [];
        foreach ($columns as $column) {
            if (! is_array($column) || ! is_string($column['attribute'] ?? null) || array_diff(array_keys($column), ['attribute', 'label', 'width']) !== []
                || (array_key_exists('label', $column) && ! is_string($column['label'])) || (array_key_exists('width', $column) && ! is_string($column['width']))) {
                return null;
            }
            $shown[] = ['attribute' => $column['attribute'], 'label' => $column['label'] ?? null, 'width' => $column['width'] ?? null];
        }
        $order = [];
        foreach ($sort as $level) {
            if (! is_array($level) || array_keys($level) !== ['attribute', 'direction'] || ! is_string($level['attribute']) || ! is_string($level['direction'])) {
                return null;
            }
            $order[] = ['attribute' => $level['attribute'], 'direction' => $level['direction']];
        }

        return ['columns' => $shown, 'sort' => $order, 'colour' => $colour];
    }

    /**
     * @param  array<mixed>  $row
     * @return ?Row
     */
    private static function row(array $row): ?array
    {
        $role = $row['role'] ?? null;
        $keys = array_keys($row);
        $values = self::listOf($row['values'] ?? null, static fn (mixed $value): bool => is_int($value) || is_string($value));
        if (($keys !== ['attribute', 'operator', 'values', 'linkage'] && $keys !== ['attribute', 'operator', 'values', 'linkage', 'role'])
            || ! is_string($row['attribute']) || ! is_string($row['operator']) || ! is_string($row['linkage']) || $values === null
            || ($role !== null && ! is_int($role)) || (array_key_exists('role', $row) && $role === null)) {
            return null;
        }
        /** @var list<int|string> $values */

        return ['attribute' => $row['attribute'], 'operator' => $row['operator'], 'values' => $values, 'linkage' => $row['linkage'], 'role' => $role];
    }

    /**
     * @param  callable(mixed): bool  $accepts
     * @return ?list<mixed>
     */
    private static function listOf(mixed $value, callable $accepts): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }
        foreach ($value as $item) {
            if (! $accepts($item)) {
                return null;
            }
        }

        return $value;
    }
}
