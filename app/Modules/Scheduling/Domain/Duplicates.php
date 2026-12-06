<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * Which bookings resemble a booking about to be saved (FR-EVT-030, ADR-0065): events and rentals
 * with the same title, the same start and a parish in common. The start is compared by the caller,
 * which reads only bookings that start at the same instant.
 */
final class Duplicates
{
    /** The key that confirms the warning about one resembling booking (ADR-0065 item 3). */
    public static function key(int $booking): string
    {
        return "duplicate:{$booking}";
    }

    /** Whether a booking of the kind and holding status takes part in the comparison (ADR-0065 item 1). */
    public static function compared(string $kind, ?string $status): bool
    {
        return in_array($kind, ['event', 'rental'], true) && $status !== 'cancelled';
    }

    /** A title as it is compared: trimmed, inner white space as one space, without regard to case. */
    public static function title(string $title): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $title)));
    }

    /**
     * The candidates that share the title and at least one parish, in the order given.
     *
     * @param  list<int>  $parishes
     * @param  list<array{id: int, title: string, parishes: list<int>}>  $candidates  bookings that start at the same instant
     * @return list<int>
     */
    public static function resembling(string $title, array $parishes, array $candidates): array
    {
        $wanted = self::title($title);
        $ids = [];
        foreach ($candidates as $candidate) {
            if (self::title($candidate['title']) === $wanted && array_intersect($parishes, $candidate['parishes']) !== []) {
                $ids[] = $candidate['id'];
            }
        }

        return $ids;
    }

    /**
     * The resembling bookings a save has not confirmed yet.
     *
     * @param  list<int>  $resembling
     * @param  list<string>  $confirmed
     * @return list<int>
     */
    public static function unconfirmed(array $resembling, array $confirmed): array
    {
        return array_values(array_filter($resembling, static fn (int $id): bool => ! in_array(self::key($id), $confirmed, true)));
    }
}
