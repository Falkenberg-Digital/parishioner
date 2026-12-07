<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * The stored form of a list definition (ADR-0077 items 1 and 2): one JSON document with its
 * version, the booking kinds and the rows of criteria. A document of another version or another
 * shape is refused, never guessed at.
 *
 * @phpstan-type Row array{attribute: string, operator: string, values: list<int|string>, linkage: string, role: ?int}
 * @phpstan-type Definition array{kinds: list<string>, criteria: list<Row>}
 */
final class DefinitionDocument
{
    public const int VERSION = 1;

    /** @param Definition $definition */
    public static function encode(array $definition): string
    {
        $criteria = [];
        foreach ($definition['criteria'] as $row) {
            $criterion = ['attribute' => $row['attribute'], 'operator' => $row['operator'], 'values' => $row['values'], 'linkage' => $row['linkage']];
            $criteria[] = $row['role'] === null ? $criterion : $criterion + ['role' => $row['role']];
        }

        return json_encode(['version' => self::VERSION, 'kinds' => $definition['kinds'], 'criteria' => $criteria], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return ?Definition null for a document of another version or shape */
    public static function decode(string $document): ?array
    {
        $decoded = json_decode($document, true);
        if (! is_array($decoded) || array_keys($decoded) !== ['version', 'kinds', 'criteria'] || $decoded['version'] !== self::VERSION) {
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

        return ['kinds' => $kinds, 'criteria' => $criteria];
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
