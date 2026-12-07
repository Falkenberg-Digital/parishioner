<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\Calendar\CalendarLists;
use App\Adapters\Http\Calendar\CalendarState;
use App\Adapters\Http\Lists\ListReaders;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\WeeklyAgenda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The weekly agenda of the account (FR-LST-023, ADR-0085 item 5): what its week view shows when the
 * address names no list, "all bookings", the main list or one list it may see.
 */
final readonly class WeeklyAgendaController
{
    public function __construct(private ListReaders $readers, private ListMarks $marks, private CalendarLists $lists) {}

    public function edit(Request $request): Response
    {
        $reader = $this->readers->of($request);
        $agenda = $this->marks->weeklyAgenda($reader);

        return Inertia::render('settings/WeeklyAgenda', [
            'choice' => $agenda->choice,
            'list' => $agenda->list,
            // Every list but the stand-in for all bookings, which is a choice of its own.
            'lists' => array_values(array_filter($this->lists->offered($reader), static fn (array $offered): bool => $offered['value'] !== CalendarState::ALL)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $choice = $request->input('choice');
        $list = $request->input('list');
        $agenda = match ($choice) {
            WeeklyAgenda::ALL => new WeeklyAgenda(WeeklyAgenda::ALL),
            WeeklyAgenda::MAIN => new WeeklyAgenda(WeeklyAgenda::MAIN),
            WeeklyAgenda::LIST => is_numeric($list) ? new WeeklyAgenda(WeeklyAgenda::LIST, (int) $list) : null,
            default => null,
        };
        if ($agenda === null || ! $this->marks->setWeeklyAgenda($this->readers->of($request), $agenda)) {
            throw ValidationException::withMessages(['list' => __('calendar.agenda.unavailable')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('calendar.agenda.saved')]);

        return to_route('weekly-agenda.edit');
    }
}
