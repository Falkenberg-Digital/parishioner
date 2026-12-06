<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\Series;
use App\Modules\Scheduling\Contracts\SeriesChange;
use App\Modules\Scheduling\Contracts\SeriesDate;
use App\Modules\Scheduling\Contracts\SeriesDateOutcome;
use App\Modules\Scheduling\Contracts\SeriesProblem;
use App\Modules\Scheduling\Contracts\SeriesRecord;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Zones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Recurring series (FR-SER-006 to FR-SER-022, ADR-0058): the form that calculates and edits the date
 * list, the series view with its report, adding dates, cancelling the future and detaching one
 * occurrence. The Scheduling module checks every right again.
 */
final readonly class SeriesController
{
    public function __construct(
        private Series $series,
        private Bookings $bookings,
        private ResourceCatalog $resources,
        private ConflictText $texts,
        private Regional $regional,
    ) {}

    /** Which holidays the rule skips (FR-SER-007 criterion 1). */
    private const array SKIP = ['skip_public_holidays' => ['nullable', 'boolean'], 'skip_school_holidays' => ['nullable', 'boolean']];

    /**
     * @param  array<mixed>  $input
     * @return array{bool, bool}
     */
    private static function skip(array $input): array
    {
        return [filter_var($input['skip_public_holidays'] ?? false, FILTER_VALIDATE_BOOL), filter_var($input['skip_school_holidays'] ?? false, FILTER_VALIDATE_BOOL)];
    }

    /** The rule form; with an interval and a last date it shows the dates they yield (FR-SER-008). */
    public function create(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $source = $this->source($booking, $account);
        $zone = $this->regional->current()->timeZone;
        $input = Validator::make($request->query(), ['interval' => ['nullable', 'integer'], 'last' => ['nullable', 'string']] + self::SKIP)->validate();
        $interval = isset($input['interval']) && is_numeric($input['interval']) ? (int) $input['interval'] : 7;
        $last = is_string($input['last'] ?? null) ? $input['last'] : null;
        [$public, $school] = self::skip($input);
        $dates = $last === null ? null : $this->series->calculate($source->id, $interval, $last, $public, $school);
        $skipped = $last === null ? [] : $this->series->skipped($source->id, $interval, $last, $public, $school);

        return Inertia::render('bookings/SeriesForm', [
            'source' => [
                'id' => $source->id,
                'title' => $source->title,
                'start' => $source->startsAt->getTimestamp(),
                'end' => $source->endsAt->getTimestamp(),
                'date' => substr(Zones::wallTime($source->startsAt, $zone), 0, 10),
            ],
            'interval' => $interval,
            'last' => $last,
            'dates' => is_array($dates) ? $dates : null,
            'skip' => ['public' => $public, 'school' => $school],
            // Each skipped date once, with the name of every holiday on it (FR-SER-010).
            'skipped' => array_map(static fn (string $date, array $holidays): array => ['date' => $date, 'holidays' => $holidays], array_keys($skipped), array_values($skipped)),
            'problem' => $dates instanceof SeriesProblem ? ['field' => $dates->field(), 'message' => __($dates->message())] : null,
            'limits' => $this->series->limits(),
        ]);
    }

    public function store(Request $request, int $booking): RedirectResponse
    {
        $account = self::account($request);
        $source = $this->source($booking, $account);
        $input = Validator::make($request->all(), [
            'interval' => ['required', 'integer'],
            'last' => ['required', 'string'],
            'dates' => ['nullable', 'array'],
            'dates.*' => ['string'],
        ] + self::SKIP)->validate();
        [$public, $school] = self::skip($input);
        $result = $this->series->create($source->id, self::int($input['interval']), self::text($input['last']), self::texts($input['dates'] ?? []), $account, $public, $school);
        if ($result instanceof SeriesProblem) {
            self::refuse($result);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('series.created')]);

        return to_route('series.show', $result);
    }

    /** The series view (FR-SER-010, FR-SER-013, FR-SER-015), at its own address. */
    public function show(Request $request, int $series): Response
    {
        $account = self::account($request);
        $record = $this->record($series);
        $zone = $this->regional->current()->timeZone;
        $origin = $this->bookings->find($record->origin);
        $future = $this->series->future($record->id);
        $titles = [];
        foreach ($this->bookings->all() as $booking) {
            $titles[$booking->id] = $booking->title;
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->shortCode;
        }

        return Inertia::render('bookings/Series', [
            'series' => [
                'id' => $record->id,
                'interval' => $record->interval,
                'last' => $record->lastDate,
                'origin' => $origin === null ? null : ['id' => $origin->id, 'title' => $origin->title],
                'generatedAt' => $record->generatedAt->getTimestamp(),
                'skipPublic' => $record->skipPublicHolidays,
                'skipSchool' => $record->skipSchoolHolidays,
            ],
            'dates' => array_map(fn (SeriesDate $date): array => [
                'date' => $date->date,
                'outcome' => $date->outcome->value,
                'booking' => $date->booking,
                'reasons' => $this->reasons($date),
                'blockers' => array_values(array_unique(array_map(static fn (Obstacle $o): int => $o->booking, $date->outcome === SeriesDateOutcome::Refused ? $date->obstacles : []))),
            ], $record->dates),
            'occurrences' => array_map(function (int $id) use ($zone, $rooms): array {
                $booking = $this->bookings->find($id) ?? throw new NotFoundHttpException;
                $date = substr(Zones::wallTime($booking->startsAt, $zone), 0, 10);

                return [
                    'id' => $booking->id,
                    'title' => $booking->title,
                    'start' => $booking->startsAt->getTimestamp(),
                    'status' => $booking->status?->value,
                    'rooms' => array_map(static fn (int $room): string => $rooms[$room] ?? '', $booking->rooms),
                    'roomApproval' => $booking->roomApproval->value,
                    'equipmentApproval' => $booking->equipmentApproval->value,
                    'seriesDate' => $booking->seriesDate,
                    'exception' => $booking->seriesDate !== null && $booking->seriesDate !== $date,
                ];
            }, $record->occurrences),
            'titles' => $titles,
            'mayExtend' => $origin !== null && $this->series->mayGenerate($origin, $account),
            'future' => ['count' => count($future), 'first' => $future === [] ? null : $future[0]->startsAt->getTimestamp()],
        ]);
    }

    public function extend(Request $request, int $series): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->record($series);
        $input = Validator::make($request->all(), ['dates' => ['required', 'array'], 'dates.*' => ['string']])->validate();
        $problem = $this->series->extend($record->id, self::texts($input['dates']), $account);
        if ($problem === SeriesProblem::NotPermitted) {
            throw new AccessDeniedHttpException;
        }
        if ($problem !== null) {
            self::refuse($problem);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('series.extended')]);

        return to_route('series.show', $record->id);
    }

    /** Cancels every future occurrence after a confirmation that states the count (FR-SER-020). */
    public function cancel(Request $request, int $series): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->record($series);
        Validator::make($request->all(), ['confirm' => ['accepted']], ['confirm.accepted' => __('series.cancel_confirm_required')])->validate();
        $refused = array_values(array_filter($this->series->cancelFuture($record->id, $account), static fn (SeriesChange $change): bool => $change->problems !== null));
        Inertia::flash('toast', $refused === []
            ? ['type' => 'success', 'message' => __('series.cancelled')]
            : ['type' => 'warning', 'message' => __('series.cancelled_partly', ['count' => (string) count($refused), 'bookings' => $this->named($refused)])]);

        return to_route('series.show', $record->id);
    }

    /** Takes one occurrence out of its series (FR-SER-014 criterion 3). */
    public function detach(Request $request, int $booking): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->bookings->find($booking);
        if ($record === null || $record->deletedAt !== null) {
            throw new NotFoundHttpException;
        }
        if (! $this->series->detach($record->id, $account)) {
            throw new AccessDeniedHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('series.detached')]);

        return to_route('bookings.show', $record->id);
    }

    /**
     * The occurrences a series-wide change refused, by date and title.
     *
     * @param  list<SeriesChange>  $changes
     */
    public function named(array $changes): string
    {
        $zone = $this->regional->current()->timeZone;

        return implode(', ', array_map(function (SeriesChange $change) use ($zone): string {
            $booking = $this->bookings->find($change->booking);

            return $booking === null ? '' : substr(Zones::wallTime($booking->startsAt, $zone), 0, 10).' '.$booking->title;
        }, $changes));
    }

    /**
     * Why a date has no occurrence, or the warnings it was created with, as text (FR-SER-013 criterion 2).
     *
     * @return list<string>
     */
    private function reasons(SeriesDate $date): array
    {
        if ($date->outcome === SeriesDateOutcome::Created) {
            return array_map($this->texts->warning(...), $date->obstacles);
        }
        if ($date->outcome === SeriesDateOutcome::Skipped) {
            // The names of the holidays as text (FR-SER-010 criteria 1 and 2).
            return $date->holidays;
        }
        $conflicts = array_map(fn (Obstacle $o): string => $this->texts->conflict(new HardConflict($o->kind, $o->resource, $o->booking, $o->type === ObstacleType::Coupled ? $o->coupling : null)), $date->obstacles);
        $fields = array_values(array_map(static fn (BookingProblem $problem): string => __($problem->message()), array_filter($date->problems, static fn (BookingProblem $problem): bool => $problem !== BookingProblem::Conflict)));

        return [...$conflicts, ...$fields];
    }

    /** A booking that may start a series: an event the account may create again for its parishes. */
    private function source(int $booking, int $account): Booking
    {
        $source = $this->bookings->find($booking);
        if ($source === null || $source->deletedAt !== null) {
            throw new NotFoundHttpException;
        }
        if ($source->series !== null || ! $this->series->mayGenerate($source, $account)) {
            throw new AccessDeniedHttpException;
        }

        return $source;
    }

    private function record(int $series): SeriesRecord
    {
        return $this->series->find($series) ?? throw new NotFoundHttpException;
    }

    private static function refuse(SeriesProblem $problem): never
    {
        throw ValidationException::withMessages([$problem->field() => __($problem->message())]);
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @return list<string> */
    private static function texts(mixed $values): array
    {
        return is_array($values) ? array_values(array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $values)) : [];
    }
}
