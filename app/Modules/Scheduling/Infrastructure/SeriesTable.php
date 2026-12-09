<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\Series;
use App\Modules\Scheduling\Contracts\SeriesChange;
use App\Modules\Scheduling\Contracts\SeriesDate;
use App\Modules\Scheduling\Contracts\SeriesDateOutcome;
use App\Modules\Scheduling\Contracts\SeriesProblem;
use App\Modules\Scheduling\Contracts\SeriesRecord;
use App\Modules\Scheduling\Domain\SeriesRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * Series of events on the booking record (ADR-0058). Every occurrence is created and saved through
 * the booking record, so the guard, the rights and the approvals apply to each as to a booking made
 * by hand; this class keeps the rule, the date list with each outcome and the series mark.
 */
final readonly class SeriesTable implements Series
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Bookings $bookings,
        private Permissions $permissions,
        private Regional $regional,
        private Clock $clock,
        private AuditTrail $audit,
        private ChangeEvents $events,
        private CalendarDays $days,
    ) {}

    public function calculate(int $booking, int $interval, string $last, bool $skipPublicHolidays = false, bool $skipSchoolHolidays = false): array|SeriesProblem
    {
        $rule = $this->rule($booking, $interval, $last);
        if ($rule instanceof SeriesProblem) {
            return $rule;
        }

        return SeriesRules::skip($rule[1], $this->holidays($rule[0], $rule[1], $skipPublicHolidays, $skipSchoolHolidays))[0];
    }

    public function skipped(int $booking, int $interval, string $last, bool $skipPublicHolidays, bool $skipSchoolHolidays): array
    {
        $rule = $this->rule($booking, $interval, $last);

        return $rule instanceof SeriesProblem ? [] : SeriesRules::skip($rule[1], $this->holidays($rule[0], $rule[1], $skipPublicHolidays, $skipSchoolHolidays))[1];
    }

    public function create(int $booking, int $interval, string $last, array $dates, int $account, bool $skipPublicHolidays = false, bool $skipSchoolHolidays = false): int|SeriesProblem
    {
        $rule = $this->rule($booking, $interval, $last);
        if ($rule instanceof SeriesProblem) {
            return $rule;
        }
        [$source, $rule] = $rule;
        if (! $this->mayGenerate($source, $account)) {
            return SeriesProblem::NotPermitted;
        }
        if ($source->series !== null) {
            // An occurrence starts no second series; its own series is extended instead.
            return SeriesProblem::InSeries;
        }
        $list = SeriesRules::list($dates);
        if (is_string($list)) {
            return SeriesProblem::from($list);
        }
        // A holiday date the user put back into the list is generated like any other date.
        $skipped = array_diff_key(SeriesRules::skip($rule, $this->holidays($source, $rule, $skipPublicHolidays, $skipSchoolHolidays))[1], array_flip($list));

        $now = $this->now();
        $id = $this->db()->table('booking_series')->insertGetId([
            'origin_booking_id' => $source->id,
            'interval_days' => $interval,
            'last_date' => $last,
            'skip_public_holidays' => $skipPublicHolidays,
            'skip_school_holidays' => $skipSchoolHolidays,
            'created_by' => $account,
            'created_at' => $now,
            'generated_at' => $now,
        ]);
        $this->audit->record('bookings.series-created', 'series', $id, null, ['origin' => $source->id, 'interval' => $interval, 'last' => $last, 'dates' => count($list), 'skip_public_holidays' => $skipPublicHolidays, 'skip_school_holidays' => $skipSchoolHolidays]);
        $this->generate($id, $source, $list, 0, $account);
        $position = count($list);
        foreach ($skipped as $date => $names) {
            $this->record($id, new SeriesDate($date, SeriesDateOutcome::Skipped, holidays: $names), $position++);
        }
        foreach (SeriesRules::removed($rule, $list, array_keys($skipped)) as $removed) {
            $this->record($id, new SeriesDate($removed, SeriesDateOutcome::Removed), $position++);
        }

        return $id;
    }

    /**
     * The source and the dates its rule yields before any holiday is skipped.
     *
     * @return array{Booking, list<string>}|SeriesProblem
     */
    private function rule(int $booking, int $interval, string $last): array|SeriesProblem
    {
        $source = $this->bookings->find($booking);
        if ($source === null) {
            return SeriesProblem::NotEvent;
        }
        $refusal = self::sourceProblem($source);
        if ($refusal !== null) {
            return $refusal;
        }
        $dates = SeriesRules::dates($this->wall($source->startsAt, 'Y-m-d'), $interval, $last);

        return is_string($dates) ? SeriesProblem::from($dates) : [$source, $dates];
    }

    /**
     * The names of the holidays a rule skips on the given dates: those of the tenant and of the
     * source's parishes (ADR-0067 item 3).
     *
     * @param  list<string>  $dates
     * @return array<string, list<string>>
     */
    private function holidays(Booking $source, array $dates, bool $public, bool $school): array
    {
        $kinds = [...($public ? [CalendarDayKind::PublicHoliday] : []), ...($school ? [CalendarDayKind::SchoolHoliday] : [])];

        return $kinds === [] ? [] : $this->days->labels($dates, $kinds, $source->parishes);
    }

    public function extend(int $series, array $dates, int $account): ?SeriesProblem
    {
        $record = $this->find($series);
        $source = $record === null ? null : $this->bookings->find($record->origin);
        if ($record === null || $source === null) {
            return SeriesProblem::NotEvent;
        }
        if (! $this->mayGenerate($source, $account)) {
            return SeriesProblem::NotPermitted;
        }
        $list = SeriesRules::list($dates);
        if (is_string($list)) {
            return SeriesProblem::from($list);
        }
        $known = array_map(static fn (SeriesDate $date): string => $date->date, $record->dates);
        if (array_intersect($list, $known) !== []) {
            return SeriesProblem::DateTaken;
        }
        if (count($known) + count($list) > SeriesRules::MAX_DATES * 2) {
            return SeriesProblem::TooMany;
        }
        [$list, $skipped] = SeriesRules::skip($list, $this->holidays($source, $list, $record->skipPublicHolidays, $record->skipSchoolHolidays));
        $this->generate($series, $source, $list, count($known), $account);
        $position = count($known) + count($list);
        foreach ($skipped as $date => $names) {
            $this->record($series, new SeriesDate($date, SeriesDateOutcome::Skipped, holidays: $names), $position++);
        }
        $this->db()->table('booking_series')->where('id', $series)->update(['generated_at' => $this->now()]);
        $this->audit->record('bookings.series-extended', 'series', $series, null, ['dates' => count($list)]);

        return null;
    }

    public function titles(): array
    {
        $titles = [];
        $rows = $this->db()->table('booking_series')->join('bookings', 'bookings.id', '=', 'booking_series.origin_booking_id')
            ->orderBy('booking_series.id')->get(['booking_series.id', 'bookings.title'])->all();
        foreach ($rows as $row) {
            if (is_numeric($row->id ?? null) && is_string($row->title ?? null)) {
                $titles[(int) $row->id] = $row->title;
            }
        }

        return $titles;
    }

    public function find(int $series): ?SeriesRecord
    {
        $row = $this->db()->table('booking_series')->where('id', $series)->first();
        if ($row === null) {
            return null;
        }
        $dates = $this->db()->table('booking_series_dates')->where('series_id', $series)->orderBy('position')->get()
            ->map(static fn (object $date): SeriesDate => self::date((array) $date))->all();
        $occurrences = $this->db()->table('bookings')->where('series_id', $series)->whereNull('deleted_at')->orderBy('starts_at')->orderBy('id')->pluck('id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all();

        return new SeriesRecord(
            $series,
            self::int($row->origin_booking_id),
            self::int($row->interval_days),
            substr(self::text($row->last_date), 0, 10),
            array_values($dates),
            array_values($occurrences),
            self::int($row->created_by),
            self::instant($row->created_at),
            self::instant($row->generated_at),
            (bool) ($row->skip_public_holidays ?? false),
            (bool) ($row->skip_school_holidays ?? false),
        );
    }

    public function limits(): array
    {
        return ['interval' => SeriesRules::MAX_INTERVAL, 'dates' => SeriesRules::MAX_DATES];
    }

    public function mayGenerate(Booking $booking, int $account): bool
    {
        if (self::sourceProblem($booking) !== null) {
            return false;
        }
        foreach ($booking->parishes as $parish) {
            if (! $this->permissions->allows($account, Permission::CreateBookings, $parish)) {
                return false;
            }
        }

        return true;
    }

    public function detach(int $booking, int $account): bool
    {
        $record = $this->bookings->find($booking);
        if ($record === null || $record->series === null || ! $this->bookings->access($record, $account)->edit) {
            return false;
        }
        $this->db()->transaction(function () use ($booking, $record, $account): void {
            $this->db()->table('bookings')->where('id', $booking)->update(['series_id' => null, 'series_date' => null, 'last_changed_by' => $account, 'last_changed_at' => $this->now()]);
            $this->audit->record('bookings.series-detached', 'booking', $booking, ['series' => $record->series], ['series' => null]);
            $this->events->record($booking, BookingChangeKind::Changed, ['series' => [$record->series, null]], $account);
        });

        return true;
    }

    public function applyToFuture(int $booking, BookingDraft $draft, int $account): array
    {
        $record = $this->bookings->find($booking);
        if ($record === null || $record->series === null) {
            return [];
        }
        $start = substr($draft->start, 0, 16);
        $end = $draft->end === null ? null : substr($draft->end, 0, 16);

        return array_map(function (Booking $occurrence) use ($draft, $start, $end, $account): SeriesChange {
            $date = $this->wall($occurrence->startsAt, 'Y-m-d');
            [$from, $until] = $end === null ? [$date.substr($start, 10), null] : SeriesRules::occurrence($date, $start, $end);

            return $this->saved($occurrence->id, self::moved($draft, $from, $until), $account);
        }, $this->future($record->series));
    }

    public function future(int $series): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->bookings->all(),
            static fn (Booking $booking): bool => $booking->series === $series && $booking->deletedAt === null && $booking->startsAt > $now,
        ));
    }

    public function cancelFuture(int $series, int $account): array
    {
        $changes = array_map(fn (Booking $occurrence): SeriesChange => $this->saved(
            $occurrence->id,
            $this->draftOf($occurrence, $this->wall($occurrence->startsAt, 'Y-m-d H:i'), $this->wall($occurrence->endsAt, 'Y-m-d H:i'), status: EventStatus::Cancelled, sameDate: true),
            $account,
        ), $this->future($series));
        $this->audit->record('bookings.series-cancelled', 'series', $series, null, ['cancelled' => count(array_filter($changes, static fn (SeriesChange $change): bool => $change->problems === null))]);

        return $changes;
    }

    /**
     * Creates one occurrence per date through the booking record and keeps each outcome; a warning
     * does not stop an occurrence, a hard conflict or another refusal does (OQ-026 a).
     *
     * @param  list<string>  $dates
     */
    private function generate(int $series, Booking $source, array $dates, int $position, int $account): void
    {
        $start = $this->wall($source->startsAt, 'Y-m-d H:i');
        $end = $this->wall($source->endsAt, 'Y-m-d H:i');
        foreach ($dates as $date) {
            if ($date === substr($start, 0, 10) && $source->series === null) {
                // The source is the occurrence of its own date (ADR-0058 item 6).
                $this->db()->transaction(function () use ($source, $series, $date, $account): void {
                    if ($this->db()->table('bookings')->where('id', $source->id)->whereNull('series_id')->update(['series_id' => $series, 'series_date' => $date]) === 1) {
                        $this->events->record($source->id, BookingChangeKind::Changed, ['series' => [null, $series]], $account);
                    }
                });
                $this->record($series, new SeriesDate($date, SeriesDateOutcome::Created, $source->id), $position++);

                continue;
            }
            [$from, $until] = SeriesRules::occurrence($date, $start, $end);
            $draft = $this->draftOf($source, $from, $until, series: $series, seriesDate: $date);
            $result = $this->bookings->create($draft, $account);
            $warnings = [];
            if ($result instanceof BookingProblems && $result->confirmable()) {
                $warnings = $result->warnings;
                $result = $this->bookings->create(self::moved($draft, $draft->start, $draft->end, $result->confirmations()), $account);
            }
            $this->record($series, is_int($result)
                ? new SeriesDate($date, SeriesDateOutcome::Created, $result, [], $warnings)
                : new SeriesDate($date, SeriesDateOutcome::Refused, null, $result->fields, array_map(self::obstacle(...), $result->conflicts)), $position++);
        }
    }

    /** Saves one occurrence, confirming the warnings the save meets (ADR-0058 item 10). */
    private function saved(int $booking, BookingDraft $draft, int $account): SeriesChange
    {
        $problems = $this->bookings->update($booking, $draft, $account);
        if ($problems !== null && $problems->confirmable()) {
            $problems = $this->bookings->update($booking, self::moved($draft, $draft->start, $draft->end, $problems->confirmations()), $account);
        }

        return new SeriesChange($booking, $problems);
    }

    /**
     * A booking as a draft at other wall times (ADR-0058 item 1): every attribute a duplicate copies.
     * The registration contact is copied, the deadline only to the same date: it belongs to one date
     * (ADR-0104 item 2).
     */
    private function draftOf(Booking $booking, string $start, ?string $end, ?EventStatus $status = null, ?int $series = null, ?string $seriesDate = null, bool $sameDate = false): BookingDraft
    {
        $deadline = $sameDate && $booking->registrationDeadline !== null ? $this->wall($booking->registrationDeadline, 'Y-m-d H:i') : '';

        return new BookingDraft(
            kind: $booking->kind,
            title: $booking->title,
            start: $start,
            end: $end,
            shortTitle: $booking->shortTitle ?? '',
            topic: $booking->topic ?? '',
            description: $booking->description ?? '',
            internalRemarks: $booking->internalRemarks ?? '',
            status: $status ?? $booking->status,
            organizer: $booking->organizer,
            contactInternalOnly: $booking->contactInternalOnly,
            rentalStatus: $booking->rentalStatus,
            externalPartyName: $booking->externalPartyName ?? '',
            externalPartyContact: $booking->externalPartyContact ?? '',
            blockReason: $booking->blockReason,
            blockNote: $booking->blockNote ?? '',
            parishes: $booking->parishes,
            rooms: $booking->rooms,
            equipment: $booking->equipment,
            contributors: $booking->contributors,
            roles: $booking->roles,
            services: $booking->services,
            publishWebsite: $booking->publishWebsite,
            publishLocalPress: $booking->publishLocalPress,
            publishNoticeBoard: $booking->publishNoticeBoard,
            publicationAreas: $booking->publicationAreas,
            printChannels: $booking->printChannels,
            advertisingChannels: $booking->advertisingChannels,
            renter: $booking->renter,
            series: $series,
            seriesDate: $seriesDate,
            registrationDeadline: $deadline,
            registrationPerson: $booking->registrationPerson,
        );
    }

    /**
     * The draft at other wall times, confirming the given warnings and resembling bookings (ADR-0065 item 2).
     *
     * @param  list<string>  $confirmed
     */
    private static function moved(BookingDraft $draft, string $start, ?string $end, array $confirmed = []): BookingDraft
    {
        return new BookingDraft(
            $draft->kind, $draft->title, $start, $end, $end === null ? $draft->durationMinutes : null, $draft->shortTitle, $draft->topic,
            $draft->description, $draft->internalRemarks, $draft->status, $draft->organizer, $draft->contactInternalOnly,
            $draft->rentalStatus, $draft->externalPartyName, $draft->externalPartyContact, $draft->blockReason, $draft->blockNote,
            $draft->parishes, $draft->rooms, $draft->equipment, $draft->contributors, $draft->roles, $draft->services,
            $draft->publishWebsite, $draft->publishLocalPress, $draft->publishNoticeBoard,
            $confirmed, $draft->renter, $draft->series, $draft->seriesDate, $draft->publicationAreas,
            $draft->printChannels, $draft->advertisingChannels, $draft->registrationDeadline, $draft->registrationPerson,
        );
    }

    private function record(int $series, SeriesDate $date, int $position): void
    {
        $details = $date->problems === [] && $date->obstacles === [] && $date->holidays === [] ? null : json_encode([
            'holidays' => $date->holidays,
            'problems' => array_map(static fn (BookingProblem $problem): string => $problem->value, $date->problems),
            'obstacles' => array_map(static fn (Obstacle $o): array => ['type' => $o->type->value, 'kind' => $o->kind->value, 'resource' => $o->resource, 'booking' => $o->booking, 'coupling' => $o->coupling], $date->obstacles),
        ], JSON_THROW_ON_ERROR);
        $this->db()->table('booking_series_dates')->insert([
            'series_id' => $series,
            'planned_date' => $date->date,
            'position' => $position,
            'outcome' => $date->outcome->value,
            'booking_id' => $date->booking,
            'details' => $details,
            'recorded_at' => $this->now(),
        ]);
    }

    /** @param array<mixed> $row */
    private static function date(array $row): SeriesDate
    {
        $details = is_string($row['details'] ?? null) ? json_decode($row['details'], true) : null;
        $details = is_array($details) ? $details : [];
        $problems = [];
        foreach (is_array($details['problems'] ?? null) ? $details['problems'] : [] as $field => $problem) {
            $known = is_string($problem) ? BookingProblem::tryFrom($problem) : null;
            if ($known !== null) {
                $problems[(string) $field] = $known;
            }
        }
        $obstacles = [];
        foreach (is_array($details['obstacles'] ?? null) ? $details['obstacles'] : [] as $o) {
            if (is_array($o)) {
                $obstacles[] = new Obstacle(ObstacleType::from(self::text($o['type'] ?? '')), ResourceKind::from(self::text($o['kind'] ?? '')), self::int($o['resource'] ?? 0), self::int($o['booking'] ?? 0), isset($o['coupling']) ? self::int($o['coupling']) : null);
            }
        }

        return new SeriesDate(
            substr(self::text($row['planned_date']), 0, 10),
            SeriesDateOutcome::from(self::text($row['outcome'])),
            isset($row['booking_id']) ? self::int($row['booking_id']) : null,
            $problems,
            $obstacles,
            array_values(array_filter(is_array($details['holidays'] ?? null) ? $details['holidays'] : [], is_string(...))),
        );
    }

    private static function obstacle(HardConflict $conflict): Obstacle
    {
        return new Obstacle($conflict->coupling === null ? ObstacleType::Taken : ObstacleType::Coupled, $conflict->kind, $conflict->resource, $conflict->booking, $conflict->coupling);
    }

    /** Why a booking cannot start a series: only an event with a parish may (ADR-0058 items 3 and 7). */
    private static function sourceProblem(Booking $booking): ?SeriesProblem
    {
        return match (true) {
            $booking->kind !== BookingKind::Event, $booking->deletedAt !== null => SeriesProblem::NotEvent,
            $booking->parishes === [] => SeriesProblem::NoParish,
            default => null,
        };
    }

    private function wall(DateTimeImmutable $instant, string $format): string
    {
        $wall = Zones::wallTime($instant, $this->regional->current()->timeZone);

        return $format === 'Y-m-d' ? substr($wall, 0, 10) : substr($wall, 0, 16);
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable(self::text($value), new DateTimeZone('UTC'));
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
