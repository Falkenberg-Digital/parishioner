<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\Lists\ListReaders;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\CalendarWeeks;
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
    public const array VIEWS = ['week'];

    public function __construct(
        private ListReaders $readers,
        private CalendarLists $lists,
        private CalendarContent $content,
        private Parishes $parishes,
        private Regional $regional,
        private Clock $clock,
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
        $today = $this->clock->now()->setTimezone(new DateTimeZone($preferences->timeZone))->format('Y-m-d');
        [$date, $moved] = CalendarWeeks::within($state->date ?? $today);
        $days = CalendarWeeks::days($date, $preferences->weekStart);
        $list = $this->lists->shown($reader, $state->list, true);
        $bookings = $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $days[0], $days[6]);
        $week = CalendarWeeks::named($date, $preferences->weekStart);
        $move = static fn (string $by): string => CalendarWeeks::within(CalendarWeeks::moved($date, $by))[0];

        return Inertia::render('calendar/Week', [
            'view' => 'week',
            'views' => self::VIEWS,
            'state' => $state->query(),
            'date' => $date,
            'moved' => $moved,
            'today' => $today,
            'days' => $days,
            'week' => $week,
            'steps' => [
                'previousYear' => $move('-1 year'),
                'previousMonth' => $move('-4 weeks'),
                'previous' => $move('-1 week'),
                'next' => $move('+1 week'),
                'nextMonth' => $move('+4 weeks'),
                'nextYear' => $move('+1 year'),
            ],
            'list' => ['value' => (string) $list->value, 'name' => $list->name, 'reason' => $list->reason, 'available' => $list->name !== null, 'shown' => $list->definition !== null],
            'lists' => $this->lists->offered($reader),
            'parishes' => array_map(static fn ($parish): array => ['value' => $parish->id, 'label' => $parish->name], array_values(array_filter($this->parishes->all(), static fn ($parish): bool => $parish->active || $parish->id === $state->parish))),
            'toggles' => ['parish' => $state->parish, 'colour' => $state->colour, 'cancelled' => $state->cancelled, 'days' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, $state->days), 'split' => $state->split, 'own' => $state->own, 'approvals' => $state->approvals, 'dedupe' => $state->dedupe],
            'dayKinds' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::holidays()),
            'result' => $bookings,
            'entries' => $this->content->entries($days, $state->days, $state->parish),
            'absences' => $this->content->absences($state->groups, $reader->person, $state->dedupe, $days[0], $days[6]),
            'clock' => $this->content->clockChanges($days),
        ]);
    }
}
