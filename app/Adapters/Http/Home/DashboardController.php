<?php

declare(strict_types=1);

namespace App\Adapters\Http\Home;

use App\Adapters\Http\Lists\CriteriaForm;
use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\ResourceNames;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Metrics\Contracts\BookingFigure;
use App\Modules\Metrics\Contracts\BookingWeek;
use App\Modules\Metrics\Contracts\Dashboard;
use App\Modules\Metrics\Contracts\DashboardFigures;
use App\Modules\Metrics\Contracts\RoomUse;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Contracts\UpcomingFigure;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Localisation\Regional;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dashboard with the key figures of the moment (ADR-0108): every signed-in account sees the
 * figures it may know. A figure the account may not see is left out, and a figure of zero stays.
 */
final readonly class DashboardController
{
    public function __construct(
        private Dashboard $dashboard,
        private ListReaders $readers,
        private ResourceNames $names,
        private Regional $regional,
    ) {}

    public function __invoke(Request $request): Response
    {
        $reader = $this->readers->of($request);

        return Inertia::render('Dashboard', [
            'figures' => $this->figures($this->dashboard->figures($reader)),
            'trends' => $this->trends($this->dashboard->trends($reader)),
        ]);
    }

    /**
     * The figures of the moment, in their order; a figure the account may not see is left out.
     *
     * @return list<array{key: string, value: int, href: string, change: int|null}>
     */
    private function figures(DashboardFigures $figures): array
    {
        $upcoming = array_map(fn (UpcomingFigure $figure): array => [
            'key' => 'next_'.$figure->days,
            'value' => $figure->starting->count,
            'href' => $this->address($figure->starting->definition),
            'change' => $figure->change,
        ], $figures->upcoming);

        return array_values(array_filter([
            $this->plain('notices', $figures->notices, route('inbox.index', absolute: false)),
            $this->plain('approvals', $figures->approvals, route('approvals.index', absolute: false)),
            $this->booking('today', $figures->today),
            ...$upcoming,
            $this->own($figures),
            $this->plain('lists', $figures->lists, route('lists.index', absolute: false)),
            $this->plain('posts_visible', $figures->postsVisible, route('posts.index', ['view' => 'published'], absolute: false)),
            $this->plain('posts_drafts', $figures->postsDrafts, route('posts.index', ['view' => 'drafts'], absolute: false)),
            $this->plain('people', $figures->people, route('people.index', absolute: false)),
            $this->plain('absent', $figures->absent, route('absences.index', absolute: false)),
        ], static fn (?array $figure): bool => $figure !== null));
    }

    /**
     * The trends of the bookings: the weeks around the current one, the days of the week and the
     * rooms of the month.
     *
     * @return array{weeks: list<array{first: string, events: int, rentals: int, blocked_periods: int, last_year: int|null}>, weekdays: list<array{day: int, bookings: int}>, rooms: list<array{name: string, this_month: int, last_month: int}>}
     */
    private function trends(Trends $trends): array
    {
        return [
            'weeks' => array_map(static fn (BookingWeek $week): array => [
                'first' => $week->first,
                'events' => $week->bookings[BookingKind::Event->value],
                'rentals' => $week->bookings[BookingKind::Rental->value],
                'blocked_periods' => $week->bookings[BookingKind::BlockedPeriod->value],
                'last_year' => $week->lastYear,
            ], $trends->weeks),
            'weekdays' => $this->weekdays($trends->weekdays),
            'rooms' => $this->rooms($trends->rooms),
        ];
    }

    /**
     * The bookings of each day of the week, in the order of the tenant's week.
     *
     * @param  array<int, int>  $weekdays
     * @return list<array{day: int, bookings: int}>
     */
    private function weekdays(array $weekdays): array
    {
        $first = $this->regional->current()->weekStart;
        $ordered = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = ($first - 1 + $offset) % 7 + 1;
            $ordered[] = ['day' => $day, 'bookings' => $weekdays[$day] ?? 0];
        }

        return $ordered;
    }

    /**
     * The rooms of the month with their names.
     *
     * @param  list<RoomUse>  $rooms
     * @return list<array{name: string, this_month: int, last_month: int}>
     */
    private function rooms(array $rooms): array
    {
        $names = [];
        foreach ($this->names->rooms() as $room) {
            $names[$room->id] = $room->name;
        }
        $list = [];
        foreach ($rooms as $room) {
            $name = $names[$room->room] ?? null;
            if ($name === null) {
                continue;
            }
            $list[] = ['name' => $name, 'this_month' => $room->thisMonth, 'last_month' => $room->lastMonth];
        }

        return $list;
    }

    /**
     * A figure with its address, or nothing when the account may not see it.
     *
     * @return ?array{key: string, value: int, href: string, change: int|null}
     */
    private function plain(string $key, ?int $value, string $href): ?array
    {
        return $value === null ? null : ['key' => $key, 'value' => $value, 'href' => $href, 'change' => null];
    }

    /**
     * A figure of bookings, with the address of the bookings behind it.
     *
     * @return array{key: string, value: int, href: string, change: int|null}
     */
    private function booking(string $key, BookingFigure $figure): array
    {
        return ['key' => $key, 'value' => $figure->count, 'href' => $this->address($figure->definition), 'change' => null];
    }

    /**
     * The bookings of the account itself, or nothing when it does not see the list of them.
     *
     * @return ?array{key: string, value: int, href: string, change: int|null}
     */
    private function own(DashboardFigures $figures): ?array
    {
        if ($figures->ownList === null || $figures->ownBookings === null) {
            return null;
        }

        return ['key' => 'own', 'value' => $figures->ownBookings, 'href' => route('lists.show', $figures->ownList->id, absolute: false), 'change' => null];
    }

    /** The address of the criteria search that asks what a figure counts (ADR-0078 item 2). */
    private function address(ListDefinition $definition): string
    {
        $rows = CriteriaForm::rows($definition);

        return route('search.advanced', [
            'kinds' => implode(',', $rows['kinds']),
            'c' => array_map(static function (array $row): array {
                if ($row['r'] === null) {
                    unset($row['r']);
                }

                return $row;
            }, $rows['rows']),
        ], absolute: false);
    }
}
