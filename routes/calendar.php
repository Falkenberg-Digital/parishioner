<?php

declare(strict_types=1);

use App\Adapters\Http\Calendar\CalendarController;
use App\Adapters\Http\Calendar\CalendarExportsController;
use App\Adapters\Http\Settings\WeeklyAgendaController;
use Illuminate\Support\Facades\Route;

// The calendar: one page per view, its whole state in the address (ADR-0085 items 1 and 2), for every signed-in account.
Route::middleware(['auth'])->group(function (): void {
    Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('calendar/week', [CalendarController::class, 'week'])->name('calendar.week');
    Route::get('calendar/month', [CalendarController::class, 'month'])->name('calendar.month');
    Route::get('calendar/day', [CalendarController::class, 'day'])->name('calendar.day');
    Route::get('calendar/year', [CalendarController::class, 'year'])->name('calendar.year');
    // The displayed period as a file and the year view as a PDF (FR-CAL-062, INT-EXP-016, ADR-0103 item 10).
    Route::get('calendar/file', [CalendarExportsController::class, 'period'])->name('calendar.file');
    Route::get('calendar/year.pdf', [CalendarExportsController::class, 'year'])->name('calendar.overview');
    // What the week view shows when its address names no list (FR-LST-023).
    Route::get('settings/weekly-agenda', [WeeklyAgendaController::class, 'edit'])->name('weekly-agenda.edit');
    Route::put('settings/weekly-agenda', [WeeklyAgendaController::class, 'update'])->name('weekly-agenda.update');
});
