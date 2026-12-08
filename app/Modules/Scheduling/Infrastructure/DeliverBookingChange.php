<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\BookingChange;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingChangeListener;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Platform\Outbox\MessageHandler;
use App\Platform\Publication\PublicationVersion;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Publication\WebsiteNotices;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Consumes a booking change event (ADR-0059 item 5): turns its payload into a `BookingChange` and
 * passes it to every registered listener, in registration order. A change may change what public
 * output shows, so it raises the publication version (ADR-0100 item 8).
 */
final readonly class DeliverBookingChange implements MessageHandler
{
    /** @param iterable<BookingChangeListener> $listeners */
    public function __construct(
        private iterable $listeners,
        private PublicationVersion $version,
        private WebsiteNotices $notices,
        private Bookings $bookings,
        private WebPublication $publication,
    ) {}

    public function handle(string $key, array $payload): void
    {
        $change = self::change($payload);
        foreach ($this->listeners as $listener) {
            $listener->changed($change);
        }
        $this->version->raise();
        // The website hears of a published booking, and of one that left publication (ADR-0100 item 12).
        $booking = $this->bookings->find($change->booking);
        $this->notices->changed(PublicIdentifiers::BOOKING, $change->booking, $booking !== null && $this->publication->state($booking) === WebPublicationState::Ready);
    }

    /** @param array<string, mixed> $payload */
    public static function change(array $payload): BookingChange
    {
        $changes = [];
        foreach (is_array($payload['changes'] ?? null) ? $payload['changes'] : [] as $attribute => $pair) {
            if (is_string($attribute) && is_array($pair) && array_key_exists(0, $pair) && array_key_exists(1, $pair)) {
                $changes[$attribute] = [$pair[0], $pair[1]];
            }
        }
        $at = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', is_string($payload['at'] ?? null) ? $payload['at'] : '', new DateTimeZone('UTC'));

        return new BookingChange(
            self::int($payload['booking'] ?? null),
            self::int($payload['revision'] ?? null),
            BookingKind::from(is_string($payload['kind'] ?? null) ? $payload['kind'] : ''),
            BookingChangeKind::from(is_string($payload['change'] ?? null) ? $payload['change'] : ''),
            $changes,
            is_int($payload['account'] ?? null) ? $payload['account'] : null,
            $at === false ? throw new InvalidArgumentException('A booking change event without its instant.') : $at,
        );
    }

    private static function int(mixed $value): int
    {
        return is_int($value) ? $value : throw new InvalidArgumentException('A booking change event without its booking or revision.');
    }
}
