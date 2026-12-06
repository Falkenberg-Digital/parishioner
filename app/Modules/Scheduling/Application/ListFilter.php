<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Application;

use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingListing;
use App\Modules\Scheduling\Domain\ColourRules;
use App\Modules\Scheduling\Domain\ListCriteria;

/** Applies the rule of the list criteria to bookings (FR-BKG-032, ADR-0064 item 6). */
final class ListFilter implements BookingListing
{
    public function criteria(): array
    {
        return array_keys(ListCriteria::APPLIES);
    }

    public function appliesTo(string $criterion): array
    {
        return ListCriteria::APPLIES[$criterion] ?? [];
    }

    public function filter(array $input): array
    {
        return ListCriteria::filter($input);
    }

    public function refused(array $filter): ?string
    {
        return ListCriteria::refused($filter);
    }

    public function matches(array $filter, Booking $booking, string $position, array $conflicts = []): bool
    {
        return ListCriteria::matches($filter, [
            'kind' => $booking->kind->value,
            'parishes' => $booking->parishes,
            'rooms' => $booking->rooms,
            'equipment' => $booking->equipment,
            'status' => $booking->status?->value,
            'publicationAreas' => $booking->publicationAreas,
            'position' => $position,
            'rentalStatus' => $booking->rentalStatus,
            'blockReason' => $booking->blockReason,
            'roomConflicts' => $conflicts['rooms'] ?? [],
            'equipmentConflicts' => $conflicts['equipment'] ?? [],
        ]);
    }

    public function colourRules(): array
    {
        return ColourRules::RULES;
    }

    public function marks(string $rule, array $bookings, array $positions): array
    {
        return ColourRules::marks($rule, array_map(static fn (Booking $booking): array => [
            'id' => $booking->id,
            'series' => $booking->series,
            'position' => $positions[$booking->id] ?? 'none',
        ], $bookings));
    }
}
