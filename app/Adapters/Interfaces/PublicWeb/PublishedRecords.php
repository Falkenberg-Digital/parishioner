<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\PublicWeb;

use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use DateTimeImmutable;

/**
 * Which records public output shows (FR-PUB-009, FR-PUB-011, FR-PUB-044, FR-PUB-045, INT-WEB-001,
 * INT-WEB-004, INT-WEB-020, ADR-0100 items 4 and 5): a booking while its website state is ready, a
 * post while it is published and has an area; a request for an area takes its sub-areas too.
 */
final readonly class PublishedRecords
{
    public function __construct(
        private Bookings $bookings,
        private WebPublication $publication,
        private NewsPosts $posts,
        private BookingCatalogs $catalogs,
    ) {}

    /**
     * The published bookings of the areas that overlap the period, by start.
     *
     * @param  list<int>  $areas
     * @return list<Booking>
     */
    public function bookings(array $areas, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $candidates = array_values(array_filter($this->bookings->all(), static fn (Booking $booking): bool => $booking->endsAt > $from && $booking->startsAt < $until && array_intersect($booking->publicationAreas, $areas) !== []));

        return $this->ready($candidates);
    }

    public function booking(int $id): ?Booking
    {
        $booking = $this->bookings->find($id);

        return $booking === null ? null : ($this->ready([$booking])[0] ?? null);
    }

    /**
     * The published posts of the areas, newest start first.
     *
     * @param  list<int>  $areas
     * @return list<NewsPost>
     */
    public function posts(array $areas): array
    {
        return array_values(array_filter($this->posts->all(), static fn (NewsPost $post): bool => self::shown($post) && array_intersect($post->areas, $areas) !== []));
    }

    public function post(int $id): ?NewsPost
    {
        $post = $this->posts->find($id);

        return $post !== null && self::shown($post) ? $post : null;
    }

    /** The booking an event post announces, while it is published. */
    public function eventBooking(NewsPost $post): ?Booking
    {
        return $post->event === null ? null : $this->booking($post->event->booking);
    }

    public static function shown(NewsPost $post): bool
    {
        return $post->state === PostState::Published && $post->areas !== [];
    }

    /**
     * The area and its sub-areas, if it is an active area (FR-PUB-045).
     *
     * @return list<int>
     */
    public function subtree(int $area): array
    {
        $areas = [];
        foreach ($this->catalogs->entries(CatalogKind::PublicationArea) as $entry) {
            if ($entry->active && ($entry->id === $area || $entry->parent === $area)) {
                $areas[] = $entry->id;
            }
        }

        return in_array($area, $areas, true) ? $areas : [];
    }

    /**
     * @param  list<Booking>  $bookings
     * @return list<Booking>
     */
    private function ready(array $bookings): array
    {
        $states = $bookings === [] ? [] : $this->publication->states($bookings);

        return array_values(array_filter($bookings, static fn (Booking $booking): bool => ($states[$booking->id] ?? null) === WebPublicationState::Ready));
    }
}
