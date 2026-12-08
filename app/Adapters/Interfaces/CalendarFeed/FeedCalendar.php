<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\CalendarFeed;

use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Lists\Contracts\FeedSelection;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Platform\Export\FeedSettings;
use App\Platform\Export\ICalendar;
use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The calendar of a feed in its format (INT-CAL-004 to INT-CAL-009, INT-CAL-016, INT-CAL-017,
 * INT-CAL-022, INT-CAL-024, FR-USR-020 to FR-USR-022, ADR-0102 items 7 and 8). Only this class
 * decides which field of a booking reaches a feed.
 */
final readonly class FeedCalendar
{
    public const string PRODUCT = '-//Parishioner//Calendar feed//EN';

    /** Local days an entry of the occupancy plan with default times spans at most. */
    private const int DAYS = 31;

    public function __construct(
        private Bookings $bookings,
        private ResourceCatalog $resources,
        private BookingCatalogs $catalogs,
        private People $people,
        private WebPublication $publication,
        private FeedSettings $settings,
        private TenantName $tenant,
        private Regional $regional,
        private Clock $clock,
    ) {}

    public function of(FeedSelection $selection, string $host): string
    {
        $zone = $this->regional->current()->timeZone;
        $found = [];
        foreach ($this->bookings->some($selection->bookings) as $booking) {
            $found[$booking->id] = $booking;
        }
        $shown = $this->shown(array_values(array_filter(array_map(static fn (int $id): ?Booking => $found[$id] ?? null, $selection->bookings))), $selection->format);
        $places = $this->places();
        $events = [];
        foreach ($shown as $booking) {
            foreach ($this->entries($booking, $selection, $places, $zone, $host) as $event) {
                $events[] = $event;
            }
        }
        $now = $this->clock->now();
        $from = array_reduce($shown, static fn (DateTimeImmutable $first, Booking $booking): DateTimeImmutable => min($first, $booking->startsAt), $now);
        $until = array_reduce($shown, static fn (DateTimeImmutable $last, Booking $booking): DateTimeImmutable => max($last, $booking->endsAt), $now->add(new DateInterval('P1D')));
        $minutes = $this->settings->interval();

        return ICalendar::calendarWith(self::PRODUCT, [
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.ICalendar::text($selection->name ?? $this->tenant->current()),
            'X-WR-TIMEZONE:'.$zone,
            'REFRESH-INTERVAL;VALUE=DURATION:PT'.$minutes.'M',
            'X-PUBLISHED-TTL:PT'.$minutes.'M',
        ], ICalendar::zone($zone, $from->sub(new DateInterval('P1D')), $until->add(new DateInterval('P1D'))), ...$events);
    }

    /**
     * The bookings the format shows: no deleted one; in a public format no cancelled one, and in the
     * short public format only those published on the website (INT-CAL-022, INT-CAL-024).
     *
     * @param  list<Booking>  $bookings
     * @return list<Booking>
     */
    private function shown(array $bookings, FeedFormat $format): array
    {
        $kept = array_values(array_filter($bookings, static fn (Booking $booking): bool => $booking->deletedAt === null && ! ($format->public() && $booking->status === EventStatus::Cancelled)));
        if ($format !== FeedFormat::PublicShort) {
            return $kept;
        }
        $states = $this->publication->states($kept);

        return array_values(array_filter($kept, static fn (Booking $booking): bool => ($states[$booking->id] ?? null) === WebPublicationState::Ready));
    }

    /**
     * @param  array{rooms: array<int, string>, equipment: array<int, string>}  $places
     * @return list<string>
     */
    private function entries(Booking $booking, FeedSelection $selection, array $places, string $zone, string $host): array
    {
        $format = $selection->format;
        $rooms = self::named($booking->rooms, $places['rooms']);
        $common = [
            'DTSTAMP:'.ICalendar::instant($booking->lastChangedAt),
            'CREATED:'.ICalendar::instant($booking->createdAt),
            'LAST-MODIFIED:'.ICalendar::instant($booking->lastChangedAt),
            // Rises with every change of the booking (INT-CAL-016 criterion 2).
            'SEQUENCE:'.max(0, $booking->lastChangedAt->getTimestamp() - $booking->createdAt->getTimestamp()),
        ];
        if ($format->occupancy()) {
            $occupied = [...$rooms, ...self::named($booking->equipment, $places['equipment'])];
            $lines = [...$common, 'SUMMARY:'.ICalendar::text(self::word('feeds.occupied')), ...self::optional('LOCATION', implode(', ', $occupied)), 'TRANSP:OPAQUE'];
            if ($format === FeedFormat::OccupancyPlan) {
                return [self::event("booking-{$booking->id}@{$host}", $booking->startsAt, $booking->endsAt, $zone, $lines)];
            }

            return $this->days($booking, $zone, $host, $lines);
        }
        $lines = [...$common, 'SUMMARY:'.ICalendar::text($booking->title), ...self::optional('LOCATION', implode(', ', $rooms))];
        if ($format !== FeedFormat::PublicShort) {
            $lines = [...$lines, ...self::optional('DESCRIPTION', $this->description($booking, $selection))];
        }
        if ($booking->status === EventStatus::Cancelled) {
            $lines[] = 'STATUS:CANCELLED';
        }
        if ($format === FeedFormat::OutlookCompatible) {
            $lines = [...$lines, 'TRANSP:OPAQUE', 'X-MICROSOFT-CDO-BUSYSTATUS:BUSY'];
        }

        return [self::event("booking-{$booking->id}@{$host}", $booking->startsAt, $booking->endsAt, $zone, $lines)];
    }

    /** The description, and in the internal format the people and duties the account may read (FR-USR-021). */
    private function description(Booking $booking, FeedSelection $selection): string
    {
        $text = $booking->description ?? '';
        if ($selection->format !== FeedFormat::Internal || ! $this->bookings->access($booking, $selection->account)->internal) {
            return $text;
        }
        $ids = array_values(array_unique(array_filter([
            $booking->organizer,
            ...$booking->contributors,
            ...array_map(static fn (BookingAssignment $assignment): ?int => $assignment->person, [...$booking->roles, ...$booking->services]),
        ], is_int(...))));
        $names = array_map(static fn ($name): string => $name->display(), $this->people->names($ids));
        $lines = [];
        if ($booking->organizer !== null && isset($names[$booking->organizer])) {
            $lines[] = self::word('feeds.internal.organizer', ['name' => $names[$booking->organizer]]);
        }
        $contributors = self::named($booking->contributors, $names);
        if ($contributors !== []) {
            $lines[] = self::word('feeds.internal.contributors', ['names' => implode(', ', $contributors)]);
        }
        foreach ([[CatalogKind::Role, $booking->roles], [CatalogKind::Service, $booking->services]] as [$kind, $assignments]) {
            $entries = $this->entryNames($kind);
            foreach ($assignments as $assignment) {
                $duty = $entries[$assignment->entry] ?? null;
                if ($duty !== null) {
                    $lines[] = $assignment->person !== null && isset($names[$assignment->person]) ? "{$duty}: {$names[$assignment->person]}" : $duty;
                }
            }
        }

        return trim($text."\n\n".implode("\n", $lines));
    }

    /**
     * One entry per local day the booking touches, at the default times of its kind (INT-CAL-009).
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function days(Booking $booking, string $zone, string $host, array $lines): array
    {
        [$start, $end] = $this->settings->timesOf($booking->kind->value);
        $local = new DateTimeZone($zone);
        $day = $booking->startsAt->setTimezone($local)->setTime(0, 0);
        $last = $booking->endsAt->setTimezone($local)->modify('-1 second')->setTime(0, 0);
        $events = [];
        for ($count = 0; $day <= $last && $count < self::DAYS; $count++) {
            $date = $day->format('Y-m-d');
            $events[] = self::event("booking-{$booking->id}-{$day->format('Ymd')}@{$host}", new DateTimeImmutable("{$date} {$start}", $local), new DateTimeImmutable("{$date} {$end}", $local), $zone, $lines);
            $day = $day->modify('+1 day');
        }

        return $events;
    }

    /** @param  list<string>  $lines */
    private static function event(string $uid, DateTimeImmutable $start, DateTimeImmutable $end, string $zone, array $lines): string
    {
        return ICalendar::component('VEVENT', [
            'UID:'.ICalendar::text($uid),
            'DTSTART;TZID='.$zone.':'.ICalendar::local($start, $zone),
            'DTEND;TZID='.$zone.':'.ICalendar::local($end, $zone),
            ...$lines,
        ]);
    }

    /** @return list<string> */
    private static function optional(string $name, string $value): array
    {
        return $value === '' ? [] : [$name.':'.ICalendar::text($value)];
    }

    /** @return array{rooms: array<int, string>, equipment: array<int, string>} */
    private function places(): array
    {
        $buildings = [];
        foreach ($this->resources->buildings() as $building) {
            $buildings[$building->id] = $building->name;
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = isset($buildings[$room->buildingId]) ? "{$room->name} ({$buildings[$room->buildingId]})" : $room->name;
        }
        $equipment = [];
        foreach ($this->resources->equipment() as $piece) {
            $equipment[$piece->id] = $piece->name;
        }

        return ['rooms' => $rooms, 'equipment' => $equipment];
    }

    /** @return array<int, string> */
    private function entryNames(CatalogKind $kind): array
    {
        $names = [];
        foreach ($this->catalogs->entries($kind) as $entry) {
            $label = $entry->defaultLabel();
            $names[$entry->id] = $entry->name ?? ($label === null ? '' : self::word($label));
        }

        return $names;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private static function named(array $ids, array $names): array
    {
        return array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $ids), is_string(...)));
    }

    /** @param  array<string, string>  $replace */
    private static function word(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
