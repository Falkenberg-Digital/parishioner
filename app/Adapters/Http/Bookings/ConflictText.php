<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Localisation\Regional;
use IntlDateFormatter;

/**
 * A hard conflict, a soft conflict or a tight turnaround in words, naming the resource, the other
 * booking and its time, and a coupling with its reason (FR-BKG-014, FR-BKG-008, FR-BKG-021).
 */
final readonly class ConflictText
{
    public function __construct(
        private Bookings $bookings,
        private ResourceCatalog $resources,
        private Regional $regional,
    ) {}

    public function conflict(HardConflict $conflict): string
    {
        $values = $this->holder($conflict->kind, $conflict->resource, $conflict->booking);
        if ($conflict->coupling === null) {
            return __('bookings.conflict.taken', $values);
        }
        $coupling = $this->coupling($conflict->coupling, $conflict->resource);
        if ($coupling === null) {
            return __('bookings.problem.conflict');
        }

        return $coupling['reason'] === null
            ? __('bookings.conflict.coupled', [...$values, 'room' => $coupling['room']])
            : __('bookings.conflict.coupled_reason', [...$values, ...$coupling]);
    }

    /** A soft conflict or tight turnaround in words (FR-EVT-031 criterion 3, FR-BKG-011 criterion 2). */
    public function warning(Obstacle $warning): string
    {
        $values = $this->holder($warning->kind, $warning->resource, $warning->booking);
        if ($warning->type === ObstacleType::Tight) {
            $room = array_values(array_filter($this->resources->rooms(), static fn (RoomSummary $room): bool => $room->id === $warning->resource))[0] ?? null;

            return __('bookings.warning.tight', [...$values, 'before' => (string) ($room->bufferDaysBefore ?? 0), 'after' => (string) ($room->bufferDaysAfter ?? 0)]);
        }
        $coupling = $warning->coupling === null ? null : $this->coupling($warning->coupling, $warning->resource);

        return $coupling === null
            ? __('bookings.warning.soft', $values)
            : __('bookings.warning.soft_coupled', [...$values, 'room' => $coupling['room']]);
    }

    /**
     * The resource and the other booking with its time, as the messages name them.
     *
     * @return array{resource: string, booking: string, from: string, until: string}
     */
    private function holder(ResourceKind $kind, int $resource, int $booking): array
    {
        $holder = $this->bookings->find($booking);
        $formatter = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, $this->regional->current()->timeZone);

        return [
            'resource' => $this->resourceName($kind, $resource),
            'booking' => $holder->title ?? '',
            'from' => $holder === null ? '' : (string) $formatter->format($holder->startsAt),
            'until' => $holder === null ? '' : (string) $formatter->format($holder->endsAt),
        ];
    }

    /**
     * The other room of a coupling, seen from one of its rooms, and its reason.
     *
     * @return array{room: string, reason: ?string}|null
     */
    private function coupling(int $id, int $room): ?array
    {
        foreach ($this->resources->couplings() as $coupling) {
            if ($coupling->id === $id) {
                $other = $coupling->blockingRoomId === $room ? $coupling->blockedRoomId : $coupling->blockingRoomId;

                return ['room' => $this->resourceName(ResourceKind::Room, $other), 'reason' => $coupling->reason];
            }
        }

        return null;
    }

    private function resourceName(ResourceKind $kind, int $id): string
    {
        foreach ($kind === ResourceKind::Room ? $this->resources->rooms() : $this->resources->equipment() as $resource) {
            if ($resource->id === $id) {
                return $resource->name;
            }
        }

        return '';
    }
}
