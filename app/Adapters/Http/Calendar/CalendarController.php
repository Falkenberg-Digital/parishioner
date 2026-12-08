<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\Lists\ListReaders;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\CalendarMonths;
use App\Modules\Lists\Contracts\CalendarWeeks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The calendar (FR-CAL-001 to FR-CAL-007, ADR-0085): one page per view, whose address holds the
 * whole state. Each view asks the one evaluation of its list for the bookings that occupy its
 * days and leaves the layout to the browser.
 */
final readonly class CalendarController
{
    /** The views built so far, in the order of the switcher (ADR-0085 item 18). */
    public const array VIEWS = ['week', 'month', 'day', 'year'];

    public function __construct(
        private ListReaders $readers,
        private CalendarLists $lists,
        private CalendarContent $content,
        private Parishes $parishes,
        private Regional $regional,
        private Clock $clock,
        private CalendarResources $resources,
        private Bookings $bookings,
    ) {}

    public function index(Request $request): RedirectResponse
    {
        CalendarState::read($request->query());

        return redirect()->route('calendar.week', $request->query());
    }

    public function week(Request $request): Response
    {
        $state = CalendarState::read($request->query());
        $reader = $this->readers->of($request);
        $preferences = $this->regional->current();
        $today = $this->today();
        [$date, $moved] = CalendarWeeks::within($state->date ?? $today);
        $days = CalendarWeeks::days($date, $preferences->weekStart);
        $list = $this->lists->shown($reader, $state->list, true);
        $bookings = $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $days[0], $days[6]);
        $week = CalendarWeeks::named($date, $preferences->weekStart);
        $move = static fn (string $by): string => CalendarWeeks::within(CalendarWeeks::moved($date, $by))[0];

        return Inertia::render('calendar/Week', [
            ...$this->shared($state, $reader, $date, $moved, $today, $days, $list),
            'view' => 'week',
            'week' => $week,
            'steps' => [
                'previousYear' => $move('-1 year'),
                'previousMonth' => $move('-4 weeks'),
                'previous' => $move('-1 week'),
                'next' => $move('+1 week'),
                'nextMonth' => $move('+4 weeks'),
                'nextYear' => $move('+1 year'),
            ],
            'result' => $bookings,
            'absences' => $this->content->absences($state->groups, $reader->account, $reader->person, $state->dedupe, $days[0], $days[6]),
            'clock' => $this->content->clockChanges($days),
        ]);
    }

    /**
     * The month view (FR-CAL-024 to FR-CAL-035): one row per list, the first with the list of the
     * address, each with its own list and its own bookings; or, by resource, the bookings of the
     * first row's list in one row per room and piece of equipment.
     */
    public function month(Request $request): Response
    {
        $state = CalendarState::read($request->query());
        $reader = $this->readers->of($request);
        $today = $this->today();
        [$date, $moved] = CalendarWeeks::within($state->date ?? $today);
        $days = CalendarMonths::days($date);
        $first = $this->lists->shown($reader, $state->list, false);
        $rows = [];
        foreach ([$state->list, ...$state->rows] as $index => $asked) {
            $number = $index + 1;
            $list = $index === 0 ? $first : $this->lists->shown($reader, $asked, false);
            // Resource mode shows the first row's list only; a hidden row is not evaluated.
            $shown = ! in_array($number, $state->hidden, true) && ($state->by === CalendarState::BY_LIST || $index === 0);
            $rows[] = [
                'number' => $number,
                'hidden' => in_array($number, $state->hidden, true),
                'list' => self::listOf($list),
                'result' => $shown && $list->definition !== null ? $this->content->bookings($list->definition, $reader, $state, $days[0], $days[count($days) - 1]) : null,
            ];
        }
        $move = static fn (int $months): string => CalendarWeeks::within(CalendarMonths::moved($date, $months))[0];

        return Inertia::render('calendar/Month', [
            ...$this->shared($state, $reader, $date, $moved, $today, $days, $first),
            'view' => 'month',
            'month' => CalendarMonths::named($date),
            'steps' => [
                'previousYear' => $move(-12),
                'previous' => $move(-1),
                'next' => $move(1),
                'nextYear' => $move(12),
            ],
            'rows' => $rows,
            'maxRows' => CalendarState::MAX_ROWS,
            'resources' => $state->by === CalendarState::BY_RESOURCE ? $this->content->resources() : [],
        ]);
    }

    /**
     * The day-by-resource view (FR-CAL-049 to FR-CAL-056, ADR-0085 item 20): one column per room of a
     * room group, or per piece of equipment, over the half-hour rows of one day, with the bookings
     * of the list, their open conflicts, the time no new booking could take, and whether the reader
     * may start one.
     */
    public function day(Request $request): Response
    {
        $state = CalendarState::read($request->query());
        $reader = $this->readers->of($request);
        $today = $this->today();
        [$date, $moved] = CalendarWeeks::within($state->date ?? $today);
        $list = $this->lists->shown($reader, $state->list, false);
        [$group, $available] = $this->resources->chosen($state->group);
        $columns = $this->resources->columns($group);
        $result = $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $date, $date);
        $ids = $result === null ? [] : array_map(static fn (array $booking): int => is_int($booking['id']) ? $booking['id'] : 0, $result['bookings']);
        $move = static fn (string $by): string => CalendarWeeks::within(CalendarWeeks::moved($date, $by))[0];
        $months = static fn (int $months): string => CalendarWeeks::within(CalendarMonths::shifted($date, $months))[0];
        $account = $request->user()?->getAuthIdentifier();

        return Inertia::render('calendar/Day', [
            ...$this->shared($state, $reader, $date, $moved, $today, [$date], $list),
            'view' => 'day',
            'steps' => [
                'previousYear' => $months(-12),
                'previousMonth' => $months(-1),
                'previousWeek' => $move('-1 week'),
                'previous' => $move('-1 day'),
                'next' => $move('+1 day'),
                'nextWeek' => $move('+1 week'),
                'nextMonth' => $months(1),
                'nextYear' => $months(12),
            ],
            'groups' => $this->resources->groups(),
            'group' => ['value' => $group, 'available' => $available],
            'columns' => $columns,
            'result' => $result,
            'conflicts' => $this->resources->conflicts($ids),
            'unavailable' => $this->resources->unavailable($columns, $date),
            'mayCreate' => is_int($account) && $this->bookings->mayCreate($account),
            'clock' => $this->content->clockChanges([$date]),
        ]);
    }

    /**
     * The year view (FR-CAL-012 to FR-CAL-023, ADR-0085 item 21): the bookings of the list over the
     * twelve months of one year, with the absences of the chosen staff groups; the counts, the heat
     * map and the summary of the selected day are worked out in the browser.
     */
    public function year(Request $request): Response
    {
        $state = CalendarState::read($request->query());
        $reader = $this->readers->of($request);
        $today = $this->today();
        [$date, $moved] = CalendarWeeks::within($state->date ?? $today);
        $days = CalendarMonths::year($date);
        $last = $days[count($days) - 1];
        $list = $this->lists->shown($reader, $state->list, false);
        $move = static fn (int $months): string => CalendarWeeks::within(CalendarMonths::shifted($date, $months))[0];

        return Inertia::render('calendar/Year', [
            ...$this->shared($state, $reader, $date, $moved, $today, $days, $list),
            'view' => 'year',
            'year' => (int) substr($date, 0, 4),
            'steps' => ['previous' => $move(-12), 'next' => $move(12)],
            'result' => $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $days[0], $last),
            'absences' => $this->content->absences($state->groups, $reader->account, $reader->person, $state->dedupe, $days[0], $last),
        ]);
    }

    /**
     * What every view shows: the state, the period and its days, the list and the selectors.
     *
     * @param  list<string>  $days
     * @return array<string, mixed>
     */
    private function shared(CalendarState $state, ListReader $reader, string $date, bool $moved, string $today, array $days, CalendarList $list): array
    {
        return [
            'views' => self::VIEWS,
            'state' => $state->query(),
            'date' => $date,
            'moved' => $moved,
            'today' => $today,
            'days' => $days,
            'list' => self::listOf($list),
            'lists' => $this->lists->offered($reader),
            'parishes' => array_map(static fn ($parish): array => ['value' => $parish->id, 'label' => $parish->name], array_values(array_filter($this->parishes->all(), static fn ($parish): bool => $parish->active || $parish->id === $state->parish))),
            'toggles' => ['parish' => $state->parish, 'colour' => $state->colour, 'cancelled' => $state->cancelled, 'days' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, $state->days), 'split' => $state->split, 'own' => $state->own, 'approvals' => $state->approvals, 'dedupe' => $state->dedupe, 'titles' => $state->titles, 'by' => $state->by, 'mode' => $state->mode, 'threshold' => $state->threshold, 'labels' => $state->labels],
            'dayKinds' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::holidays()),
            'dayColours' => $this->content->dayColours(),
            'entries' => $this->content->entries($days, $state->days, $state->parish),
        ];
    }

    /** @return array{value: string, name: ?string, reason: string, available: bool, shown: bool} */
    private static function listOf(CalendarList $list): array
    {
        return ['value' => (string) $list->value, 'name' => $list->name, 'reason' => $list->reason, 'available' => $list->name !== null, 'shown' => $list->definition !== null];
    }

    /** Today in the tenant's zone. */
    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format('Y-m-d');
    }
}
