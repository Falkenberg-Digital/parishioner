<?php

declare(strict_types=1);

use App\Adapters\Http\Absences\AbsencesController;
use Illuminate\Support\Facades\Route;

// The absences (ADR-0093): every signed-in account opens the view and sees what it may read; the
// People module refuses what an account may not keep.
Route::middleware(['auth'])->group(function (): void {
    Route::get('absences', [AbsencesController::class, 'index'])->name('absences.index');
    Route::get('absences/create', [AbsencesController::class, 'create'])->name('absences.create');
    Route::post('absences', [AbsencesController::class, 'store'])->name('absences.store');
    Route::get('absences/{absence}/edit', [AbsencesController::class, 'edit'])->whereNumber('absence')->name('absences.edit');
    Route::put('absences/{absence}', [AbsencesController::class, 'update'])->whereNumber('absence')->name('absences.update');
    Route::delete('absences/{absence}', [AbsencesController::class, 'destroy'])->whereNumber('absence')->name('absences.destroy');
});
