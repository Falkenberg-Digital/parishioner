<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\ResourceNames;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;

/**
 * One page of what a definition finds, as the ad-hoc search and a saved list show it until the
 * result view exists (FR-SRC-008, ADR-0078 item 10): start, title, kind, state and rooms, by start.
 */
final readonly class ListResults
{
    public function __construct(
        private ListEvaluation $evaluation,
        private Bookings $bookings,
        private ResourceNames $resources,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
    ) {}

    /** @return array{total: int, pages: int, bookings: list<array<string, mixed>>} */
    public function page(ListDefinition $definition, ListReader $reader, int $page, int $size): array
    {
        $total = $this->evaluation->count($definition, $reader->person);
        $found = $this->bookings->some($this->evaluation->page($definition, ($page - 1) * $size, $size, $reader->person));
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->shortCode;
        }
        $statuses = [];
        foreach ($this->catalogs->entries(CatalogKind::RentalStatus) as $status) {
            $statuses[$status->id] = $status;
        }

        return [
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $size)),
            'bookings' => array_map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'kind' => $booking->kind->value,
                'title' => $booking->title,
                'start' => $booking->startsAt->getTimestamp(),
                'end' => $booking->endsAt->getTimestamp(),
                'status' => $booking->status?->value,
                'rentalStatus' => isset($statuses[$booking->rentalStatus ?? 0])
                    ? ['key' => $statuses[$booking->rentalStatus ?? 0]->key, 'name' => $this->names->of($statuses[$booking->rentalStatus ?? 0])]
                    : null,
                'rooms' => array_values(array_filter(array_map(static fn (int $id): string => $rooms[$id] ?? '', $booking->rooms), static fn (string $code): bool => $code !== '')),
            ], $found),
        ];
    }
}
