<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Platform\Export\ICalendar;
use App\Platform\Time\Clock;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The views that hang off one booking, each at its own address (FR-EVT-037, ADR-0061): the
 * availability of its rooms and equipment (FR-BKG-033), the print view and the calendar export of
 * that single booking (FR-EVT-041, INT-CAL-001).
 */
final readonly class BookingViewsController
{
    public const string PRODUCT = '-//Parishioner//Booking//EN';

    public function __construct(
        private Bookings $bookings,
        private Permissions $permissions,
        private ResourceCatalog $resources,
        private Availability $availability,
        private ConflictText $texts,
        private Parishes $parishes,
        private People $people,
        private BookingDocuments $documents,
        private Clock $clock,
    ) {}

    public function availability(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        $obstacles = $record->deletedAt === null ? $this->availability->of($record) : [];

        return Inertia::render('bookings/Availability', [
            'booking' => self::head($record) + ['deleted' => $record->deletedAt !== null],
            'resources' => [
                ...array_map(fn (array $room): array => $room + $this->state(ResourceKind::Room, $room['id'], $obstacles), $this->rooms($record)),
                ...array_map(fn (array $piece): array => $piece + $this->state(ResourceKind::Equipment, $piece['id'], $obstacles), $this->equipment($record)),
            ],
            'mayMaintain' => $this->permissions->allows($account, Permission::MaintainResources),
        ]);
    }

    public function print(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        $access = $this->bookings->access($record, $account);
        $parishes = [];
        foreach ($this->parishes->all() as $parish) {
            $parishes[$parish->id] = $parish->name;
        }
        $organizer = $record->organizer !== null && (! $record->contactInternalOnly || $access->internal) ? $this->people->displayName($record->organizer) : null;

        return Inertia::render('print/Booking', [
            'booking' => self::head($record) + [
                'shortTitle' => $record->shortTitle,
                'topic' => $record->topic,
                'description' => $record->description,
                'organizer' => $organizer,
                'externalPartyName' => $record->externalPartyName,
                'parishes' => array_map(static fn (int $id): string => $parishes[$id] ?? '', $record->parishes),
                'rooms' => array_map(static fn (array $room): string => $room['name'], $this->rooms($record)),
                'equipment' => array_map(static fn (array $piece): string => $piece['name'], $this->equipment($record)),
                'documents' => array_values(array_map(
                    static fn (BookingDocument $document): string => $document->title(),
                    array_filter($this->documents->of($record->id), static fn (BookingDocument $document): bool => $document->audience === DocumentAudience::External),
                )),
            ],
        ]);
    }

    /** The booking as one calendar entry: title, start, end, location and description (INT-CAL-001, INT-CAL-004). */
    public function calendar(Request $request, int $booking): HttpResponse
    {
        $record = $this->visible($booking, self::account($request));
        if ($record->deletedAt !== null) {
            throw new NotFoundHttpException;
        }
        $event = ICalendar::event(
            "booking-{$record->id}@{$request->getHost()}",
            $this->clock->now(),
            $record->startsAt,
            $record->endsAt,
            $record->title,
            implode('; ', array_map(static fn (array $room): string => implode(', ', array_filter([$room['name'], $room['building'], $room['site']], static fn (string $part): bool => $part !== '')), $this->rooms($record))),
            $record->description,
        );

        return new HttpResponse(ICalendar::calendar(self::PRODUCT, $event), 200, [
            'Content-Type' => ICalendar::MEDIA_TYPE,
            'Content-Disposition' => "attachment; filename=\"booking-{$record->id}.ics\"",
        ]);
    }

    /**
     * Whether the resource is available, and what stands against it in words with the other booking
     * (FR-BKG-033 criteria 2 and 3). A soft conflict or a tight turnaround leaves it available.
     *
     * @param  list<Obstacle>  $obstacles
     * @return array{available: bool, obstacles: list<array{type: string, text: string, booking: int, title: string}>}
     */
    private function state(ResourceKind $kind, int $resource, array $obstacles): array
    {
        $own = array_values(array_filter($obstacles, static fn (Obstacle $obstacle): bool => $obstacle->kind === $kind && $obstacle->resource === $resource));

        return [
            'available' => array_filter($own, static fn (Obstacle $obstacle): bool => ! $obstacle->type->isWarning()) === [],
            'obstacles' => array_map(fn (Obstacle $obstacle): array => [
                'type' => $obstacle->type->value,
                'text' => $obstacle->type->isWarning()
                    ? $this->texts->warning($obstacle)
                    : $this->texts->conflict(new HardConflict($obstacle->kind, $obstacle->resource, $obstacle->booking, $obstacle->coupling)),
                'booking' => $obstacle->booking,
                'title' => $this->bookings->find($obstacle->booking)->title ?? '',
            ], $own),
        ];
    }

    /**
     * The rooms of the booking with their buffer rule and where they are.
     *
     * @return list<array{kind: string, id: int, code: string, name: string, building: string, site: string, bufferBefore: int, bufferAfter: int}>
     */
    private function rooms(Booking $booking): array
    {
        $buildings = [];
        foreach ($this->resources->buildings() as $building) {
            $buildings[$building->id] = $building;
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            if (in_array($room->id, $booking->rooms, true)) {
                $rooms[] = [
                    'kind' => ResourceKind::Room->value,
                    'id' => $room->id,
                    'code' => $room->shortCode,
                    'name' => $room->name,
                    'building' => isset($buildings[$room->buildingId]) ? $buildings[$room->buildingId]->name : '',
                    'site' => isset($buildings[$room->buildingId]) ? $buildings[$room->buildingId]->site : '',
                    'bufferBefore' => $room->bufferDaysBefore,
                    'bufferAfter' => $room->bufferDaysAfter,
                ];
            }
        }

        return $rooms;
    }

    /** @return list<array{kind: string, id: int, name: string}> */
    private function equipment(Booking $booking): array
    {
        $equipment = [];
        foreach ($this->resources->equipment() as $piece) {
            if (in_array($piece->id, $booking->equipment, true)) {
                $equipment[] = ['kind' => ResourceKind::Equipment->value, 'id' => $piece->id, 'name' => $piece->name];
            }
        }

        return $equipment;
    }

    /** @return array{id: int, kind: string, title: string, start: int, end: int} */
    private static function head(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'kind' => $booking->kind->value,
            'title' => $booking->title,
            'start' => $booking->startsAt->getTimestamp(),
            'end' => $booking->endsAt->getTimestamp(),
        ];
    }

    /** A booking the account may see (ADR-0051 item 3); otherwise not found. */
    private function visible(int $id, int $account): Booking
    {
        $booking = $this->bookings->find($id);
        if ($booking === null || ($booking->deletedAt !== null && $booking->deletedBy !== $account && ! $this->permissions->allows($account, Permission::AdministerTenant))) {
            throw new NotFoundHttpException;
        }

        return $booking;
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }
}
