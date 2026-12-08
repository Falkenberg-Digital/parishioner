<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\InfoMonitor;

use App\Modules\Lists\Contracts\InfoMonitors;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\PublicChannel;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Platform\Infrastructure\Settings\TenantName;
use Illuminate\Http\Request;
use Inertia\Inertia;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The screen an info monitor address opens without a sign-in (FR-PUB-059, FR-LST-065, ADR-0100
 * item 13, ADR-0101): the bookings of one saved list that have not ended, in the list's order, with
 * the fields the website shows and nothing more. Every token that opens no monitor gets the same answer.
 */
final readonly class InfoMonitorController
{
    public function __construct(
        private InfoMonitors $monitors,
        private Bookings $bookings,
        private ResourceCatalog $resources,
        private Directory $directory,
        private TenantName $tenant,
    ) {}

    public function show(Request $request, #[SensitiveParameter] string $token): Response
    {
        $ids = $this->monitors->open($token);
        if ($ids === null) {
            return self::guarded(Inertia::render('monitor/Unavailable')->toResponse($request)->setStatusCode(404));
        }
        $found = [];
        foreach ($this->bookings->some($ids) as $booking) {
            $found[$booking->id] = $booking;
        }

        return self::guarded(Inertia::render('monitor/Monitor', [
            'tenant' => $this->tenant->current(),
            'bookings' => $this->fields(array_values(array_filter(array_map(static fn (int $id): ?Booking => $found[$id] ?? null, $ids)))),
        ])->toResponse($request));
    }

    /**
     * The published fields of the bookings (ADR-0101 item 5): no internal identifier, remark or
     * contact, and an organizer only when the tenant shows that person on the website.
     *
     * @param  list<Booking>  $bookings
     * @return list<array<string, mixed>>
     */
    private function fields(array $bookings): array
    {
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->name;
        }
        $people = [];
        foreach ($this->directory->published(PublicChannel::Website) as $person) {
            $people[$person->id] = $person->name->display();
        }

        return array_map(static fn (Booking $booking): array => [
            'title' => $booking->title,
            'shortTitle' => $booking->shortTitle,
            'topic' => $booking->topic,
            'start' => $booking->startsAt->getTimestamp(),
            'end' => $booking->endsAt->getTimestamp(),
            'rooms' => array_values(array_map(static fn (int $room): string => $rooms[$room], array_filter($booking->rooms, static fn (int $room): bool => isset($rooms[$room])))),
            'organizer' => $booking->organizer === null || $booking->contactInternalOnly ? null : ($people[$booking->organizer] ?? null),
        ], $bookings);
    }

    /** Nothing keeps the screen or lists it (ADR-0101 item 6); other sites learn no address from it (ADR-0040). */
    private static function guarded(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
