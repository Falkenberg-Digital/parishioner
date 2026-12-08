<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Publication\WebsiteDeliveries;
use App\Platform\Publication\WebsiteDelivery;

/**
 * What the website currently receives, for the tenant administrator (INT-WEB-019, ADR-0100 item
 * 12): each published booking and post with its areas and the state of its last change notice, the
 * time and reason of a failed attempt included. Titles and area names only, no personal data.
 */
final readonly class WebsiteStatus
{
    public function __construct(
        private Bookings $bookings,
        private WebPublication $publication,
        private NewsPosts $posts,
        private BookingCatalogs $catalogs,
        private WebsiteDeliveries $deliveries,
    ) {}

    /** @return list<array{kind: string, title: string, areas: list<string>, state: string|null, attemptedAt: int|null, reason: string|null}> */
    public function records(): array
    {
        $names = [];
        foreach ($this->catalogs->entries(CatalogKind::PublicationArea) as $entry) {
            $names[$entry->id] = $entry->name ?? '';
        }
        $candidates = array_values(array_filter($this->bookings->all(), static fn (Booking $booking): bool => $booking->publishWebsite && $booking->publicationAreas !== []));
        $states = $candidates === [] ? [] : $this->publication->states($candidates);
        $bookings = array_values(array_filter($candidates, static fn (Booking $booking): bool => ($states[$booking->id] ?? null) === WebPublicationState::Ready));
        $posts = array_values(array_filter($this->posts->all(), static fn (NewsPost $post): bool => $post->state === PostState::Published && $post->areas !== []));
        $bookingDeliveries = $this->deliveries->many(PublicIdentifiers::BOOKING, array_map(static fn (Booking $booking): int => $booking->id, $bookings));
        $postDeliveries = $this->deliveries->many(PublicIdentifiers::POST, array_map(static fn (NewsPost $post): int => $post->id, $posts));

        return [
            ...array_map(static fn (Booking $booking): array => self::row(PublicIdentifiers::BOOKING, $booking->title, $booking->publicationAreas, $names, $bookingDeliveries[$booking->id] ?? null), $bookings),
            ...array_map(static fn (NewsPost $post): array => self::row(PublicIdentifiers::POST, $post->title, $post->areas, $names, $postDeliveries[$post->id] ?? null), $posts),
        ];
    }

    /**
     * The last notice of one record, for its own page.
     *
     * @return array{state: string, attemptedAt: int|null, reason: string|null}|null
     */
    public function delivery(string $kind, int $record): ?array
    {
        $delivery = $this->deliveries->of($kind, $record);

        return $delivery === null ? null : self::state($delivery);
    }

    /**
     * @param  list<int>  $areas
     * @param  array<int, string>  $names
     * @return array{kind: string, title: string, areas: list<string>, state: string|null, attemptedAt: int|null, reason: string|null}
     */
    private static function row(string $kind, string $title, array $areas, array $names, ?WebsiteDelivery $delivery): array
    {
        $state = $delivery === null ? ['state' => null, 'attemptedAt' => null, 'reason' => null] : self::state($delivery);

        return ['kind' => $kind, 'title' => $title, 'areas' => array_map(static fn (int $area): string => $names[$area] ?? '', $areas)] + $state;
    }

    /** @return array{state: string, attemptedAt: int|null, reason: string|null} */
    private static function state(WebsiteDelivery $delivery): array
    {
        return ['state' => $delivery->state, 'attemptedAt' => $delivery->attemptedAt?->getTimestamp(), 'reason' => $delivery->reason];
    }
}
