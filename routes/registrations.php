<?php

declare(strict_types=1);

use App\Adapters\Http\Registration\RegistrationsController;
use Illuminate\Support\Facades\Route;

// The registration requests of an event (ADR-0104 items 5 to 7): the module decides whether they
// exist, the controller who may record and read them.
Route::middleware(['auth'])->group(function (): void {
    Route::get('bookings/{booking}/registrations', [RegistrationsController::class, 'index'])->whereNumber('booking')->name('registrations.index');
    Route::post('bookings/{booking}/registrations', [RegistrationsController::class, 'store'])->whereNumber('booking')->name('registrations.store');
    Route::put('registrations/{entry}/status', [RegistrationsController::class, 'status'])->whereNumber('entry')->name('registrations.status');
});
