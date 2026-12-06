<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The criteria of the booking list of phase P2 and the kinds each applies to (FR-BKG-032,
 * ADR-0064, and the conflicts of ADR-0069 item 6): a criterion in use returns no booking of a kind it does not apply to, criteria are
 * combined with "and", and a filter that asks for kinds a criterion does not apply to is refused.
 *
 * @phpstan-type Filter array<string, list<string>>
 * @phpstan-type Facts array{kind: string, parishes: list<int>, rooms: list<int>, equipment: list<int>, status: ?string, publicationAreas: list<int>, position: string, rentalStatus: ?int, blockReason: ?int, roomConflicts: list<string>, equipmentConflicts: list<string>}
 */
final class ListCriteria
{
    public const string KIND = 'booking_kind';

    /** The value of the publication areas that finds bookings without an area (FR-EVT-021 criterion 2). */
    public const string NO_AREA = 'none';

    private const array ALL = ['event', 'rental', 'blocked_period'];

    /** The applicable kinds of each criterion, as in the default table of FR-SRC-019. */
    public const array APPLIES = [
        self::KIND => self::ALL,
        'parishes' => self::ALL,
        'rooms' => self::ALL,
        'equipment' => self::ALL,
        'status' => ['event'],
        'publication_areas' => ['event'],
        'occurrence_position' => ['event'],
        'rental_status' => ['rental'],
        'blocked_reason' => ['blocked_period'],
        'room_conflicts' => self::ALL,
        'equipment_conflicts' => self::ALL,
    ];

    /**
     * The filter without unknown criteria and without criteria that name no value.
     *
     * @param  array<array-key, mixed>  $input
     * @return Filter
     */
    public static function filter(array $input): array
    {
        $filter = [];
        foreach (array_keys(self::APPLIES) as $criterion) {
            $values = $input[$criterion] ?? [];
            $values = array_values(array_unique(array_filter(array_map(
                static fn (mixed $value): string => is_string($value) || is_int($value) ? trim((string) $value) : '',
                is_array($values) ? $values : [$values],
            ), static fn (string $value): bool => $value !== '')));
            if ($values !== []) {
                $filter[$criterion] = $values;
            }
        }

        return $filter;
    }

    /**
     * The kinds a filter can return: those every criterion in use applies to and, when the kind is
     * a criterion itself, only the kinds it names.
     *
     * @param  Filter  $filter
     * @return list<string>
     */
    public static function kinds(array $filter): array
    {
        $kinds = self::ALL;
        foreach ($filter as $criterion => $values) {
            $kinds = array_intersect($kinds, $criterion === self::KIND ? $values : (self::APPLIES[$criterion] ?? []));
        }

        return array_values($kinds);
    }

    /**
     * The first criterion in use that applies to none of the kinds the filter asks for, or null
     * (ADR-0064 item 3).
     *
     * @param  Filter  $filter
     */
    public static function refused(array $filter): ?string
    {
        $asked = $filter[self::KIND] ?? [];
        if ($asked === []) {
            return null;
        }
        foreach (array_keys($filter) as $criterion) {
            if (array_intersect($asked, self::APPLIES[$criterion] ?? []) === []) {
                return $criterion;
            }
        }

        return null;
    }

    /**
     * Whether a booking is in the filtered list.
     *
     * @param  Filter  $filter
     * @param  Facts  $booking
     */
    public static function matches(array $filter, array $booking): bool
    {
        if (self::refused($filter) !== null || ! in_array($booking['kind'], self::kinds($filter), true)) {
            return false;
        }
        foreach ($filter as $criterion => $values) {
            $held = match ($criterion) {
                'parishes' => $booking['parishes'],
                'rooms' => $booking['rooms'],
                'equipment' => $booking['equipment'],
                'status' => [$booking['status']],
                'publication_areas' => $booking['publicationAreas'] === [] ? [self::NO_AREA] : $booking['publicationAreas'],
                'occurrence_position' => [$booking['position']],
                'rental_status' => [$booking['rentalStatus']],
                'blocked_reason' => [$booking['blockReason']],
                'room_conflicts' => $booking['roomConflicts'],
                'equipment_conflicts' => $booking['equipmentConflicts'],
                default => [$booking['kind']],
            };
            if (array_intersect($values, array_map(static fn (int|string|null $value): string => (string) $value, $held)) === []) {
                return false;
            }
        }

        return true;
    }
}
