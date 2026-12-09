<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventLink;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Domain\EventPeriods;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Time\Clock;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The link of event posts to their bookings and the period derived from it (FR-PUB-034 to FR-PUB-042,
 * ADR-0099 item 13). The modes are stored here; the period they give is written to the news post
 * like that of any post, so publishing reads every post alike. A booking's change event moves the
 * period again without touching the modes.
 *
 * @phpstan-type Stored array{post: int, booking: int, timing: EventTiming, firstFinished: ?DateTimeImmutable}
 */
final readonly class EventPosts
{
    public const string TABLE = 'event_posts';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private Bookings $bookings,
        private OptionalModules $modules,
    ) {}

    /** The booking an event post may be made for: it exists and is not deleted. */
    public function booking(int $booking): ?Booking
    {
        $found = $this->bookings->find($booking);

        return $found === null || $found->deletedAt !== null ? null : $found;
    }

    public function postOf(int $booking): ?int
    {
        $post = $this->db()->table(self::TABLE)->where('booking_id', $booking)->value('news_post_id');

        return is_numeric($post) ? (int) $post : null;
    }

    /** @return Stored|null */
    public function of(int $post): ?array
    {
        return $this->many([$post])[$post] ?? null;
    }

    /**
     * The period columns of the news post that the timing gives, or why not. Leniently, for a booking
     * that moved, an end before the start closes the period instead of refusing it.
     *
     * @return array{start_date: string, start_time: ?string, end_date: string, end_time: ?string, starts_at: string, ends_at: string}|PostProblem
     */
    public function period(EventTiming $timing, Booking $booking, ?DateTimeImmutable $firstFinished, string $zone, bool $lenient = false): array|PostProblem
    {
        $problem = match (true) {
            $timing->startMode === EventStartMode::Fixed && $timing->start === null => PostProblem::StartMissing,
            $timing->startMode === EventStartMode::RelativeToBooking && abs($timing->offsetDays) > EventPeriods::OFFSET_DAYS => PostProblem::OffsetOutOfRange,
            // Only with the registration module on and a deadline on the booking (FR-REG-004, ADR-0104 item 4).
            $timing->endMode === EventEndMode::RegistrationDeadline && ($booking->registrationDeadline === null || ! $this->modules->isEnabled(OptionalModules::REGISTRATION)) => PostProblem::RegistrationUnavailable,
            $timing->endMode === EventEndMode::Fixed && $timing->end === null => PostProblem::EndMissing,
            default => null,
        };
        if ($problem !== null) {
            return $problem;
        }
        $starts = EventPeriods::starts($timing->startMode->value, $timing->start?->date, $timing->start?->time, $timing->offsetDays, $booking->startsAt, $firstFinished, $this->clock->now(), $zone);
        $ends = EventPeriods::ends($timing->endMode->value, $timing->end?->date, $timing->end?->time, $booking->startsAt, $zone, $booking->registrationDeadline);
        if ($ends <= $starts && ! $lenient) {
            return PostProblem::EndBeforeStart;
        }
        // A booking moved before the post's start leaves an empty period: the post is not shown.
        $ends = max($ends, $starts);
        [$startDate, $startTime] = $timing->startMode === EventStartMode::Fixed && $timing->start !== null ? [$timing->start->date, $timing->start->time] : self::wall($starts, $zone);
        [$endDate, $endTime] = $timing->endMode === EventEndMode::Fixed && $timing->end !== null ? [$timing->end->date, $timing->end->time] : self::wall($ends, $zone);

        return [
            'start_date' => $startDate,
            'start_time' => $startTime,
            'end_date' => $endDate,
            'end_time' => $endTime,
            'starts_at' => $starts->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            'ends_at' => $ends->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
        ];
    }

    /** Stores the link and modes of a new event post; call inside its transaction. */
    public function link(int $post, int $booking, EventTiming $timing): void
    {
        $this->db()->table(self::TABLE)->insert(['news_post_id' => $post, 'booking_id' => $booking] + self::columns($timing));
    }

    public function retime(int $post, EventTiming $timing): void
    {
        $this->db()->table(self::TABLE)->where('news_post_id', $post)->update(self::columns($timing));
    }

    /** Records the moment an immediate event post was first finished; whether it was the first time. */
    public function finished(int $post, DateTimeImmutable $at): bool
    {
        return $this->db()->table(self::TABLE)->where('news_post_id', $post)->whereNull('first_finished_at')
            ->update(['first_finished_at' => $at->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT)]) === 1;
    }

    /**
     * The links of the posts, by post, with the title and lead that stand in for empty ones.
     *
     * @param  list<int>  $posts
     * @return array<int, Stored>
     */
    public function many(array $posts): array
    {
        $links = [];
        foreach ($posts === [] ? [] : $this->db()->table(self::TABLE)->whereIn('news_post_id', $posts)->get() as $row) {
            $post = self::int($row->news_post_id ?? null);
            $finished = is_string($row->first_finished_at ?? null) ? DateTimeImmutable::createFromFormat(self::FORMAT, $row->first_finished_at, new DateTimeZone('UTC')) : false;
            $links[$post] = [
                'post' => $post,
                'booking' => self::int($row->booking_id ?? null),
                'timing' => new EventTiming(
                    EventStartMode::from(self::text($row->start_mode ?? null)),
                    EventEndMode::from(self::text($row->end_mode ?? null)),
                    is_string($row->start_date ?? null) ? new PostMoment(substr($row->start_date, 0, 10), is_string($row->start_time ?? null) ? $row->start_time : null) : null,
                    self::int($row->start_offset_days ?? null),
                    is_string($row->end_date ?? null) ? new PostMoment(substr($row->end_date, 0, 10), is_string($row->end_time ?? null) ? $row->end_time : null) : null,
                ),
                'firstFinished' => $finished === false ? null : $finished,
            ];
        }

        return $links;
    }

    /**
     * The event links of read posts, with the booking's title and lead where the post's are empty.
     *
     * @param  array<int, array{title: string, lead: string}>  $texts  the stored title and lead by post
     * @return array<int, array{link: EventLink, title: string, lead: string}>
     */
    public function resolve(array $texts): array
    {
        $links = $this->many(array_keys($texts));
        $bookings = [];
        foreach ($links === [] ? [] : $this->bookings->some(array_values(array_unique(array_column($links, 'booking')))) as $booking) {
            $bookings[$booking->id] = $booking;
        }
        $resolved = [];
        foreach ($links as $post => $link) {
            $booking = $bookings[$link['booking']] ?? null;
            $title = $texts[$post]['title'];
            $lead = $texts[$post]['lead'];
            $resolved[$post] = [
                'link' => new EventLink($link['booking'], $link['timing'], $title, $lead),
                'title' => $title === '' ? $booking->title ?? '' : $title,
                'lead' => $lead === '' ? EventPeriods::lead($booking?->description) : $lead,
            ];
        }

        return $resolved;
    }

    /** @return array<string, mixed> */
    private static function columns(EventTiming $timing): array
    {
        $fixedStart = $timing->startMode === EventStartMode::Fixed ? $timing->start : null;
        $fixedEnd = $timing->endMode === EventEndMode::Fixed ? $timing->end : null;

        return [
            'start_mode' => $timing->startMode->value,
            'start_date' => $fixedStart?->date,
            'start_time' => $fixedStart?->time,
            'start_offset_days' => $timing->startMode === EventStartMode::RelativeToBooking ? $timing->offsetDays : 0,
            'end_mode' => $timing->endMode->value,
            'end_date' => $fixedEnd?->date,
            'end_time' => $fixedEnd?->time,
        ];
    }

    /** @return array{string, string} the local date and time of day of an instant */
    private static function wall(DateTimeImmutable $instant, string $zone): array
    {
        $wall = Zones::wallTime($instant, $zone);

        return [substr($wall, 0, 10), substr($wall, 11, 5)];
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
