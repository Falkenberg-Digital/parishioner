<?php

declare(strict_types=1);

namespace Tests\Support;

/** Reads the result view of a list or a search as its page receives it (ADR-0080). */
trait ResultCells
{
    /**
     * What one column shows, booking by booking; null for a booking without a cell of the column.
     *
     * @return list<int|string|null>
     */
    protected static function column(mixed $result, string $attribute): array
    {
        self::assertIsArray($result);
        self::assertIsArray($result['columns']);
        self::assertIsArray($result['bookings']);
        $position = array_search($attribute, array_column($result['columns'], 'attribute'), true);
        self::assertIsInt($position, "The result has no column {$attribute}.");
        $shown = [];
        foreach ($result['bookings'] as $booking) {
            $value = is_array($booking) && is_array($booking['cells'] ?? null) && is_array($booking['cells'][$position] ?? null) ? ($booking['cells'][$position]['v'] ?? null) : null;
            $shown[] = is_int($value) || is_string($value) ? $value : null;
        }

        return $shown;
    }

    /**
     * The titles of the bookings of a result, in its order.
     *
     * @return list<string>
     */
    protected static function titlesOf(mixed $result): array
    {
        return array_map(strval(...), self::column($result, 'title'));
    }
}
