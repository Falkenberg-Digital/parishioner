<?php

declare(strict_types=1);

use App\Adapters\Http\Bookings\BookingDocumentsController;
use App\Adapters\Http\Bookings\BookingsController;
use Illuminate\Support\Facades\Route;

// The booking record: every signed-in account sees bookings; the Scheduling module decides who creates, edits and deletes (ADR-0051).
Route::middleware(['auth'])->prefix('bookings')->name('bookings.')->group(function (): void {
    Route::get('/', [BookingsController::class, 'index'])->name('index');
    Route::get('create', [BookingsController::class, 'create'])->name('create');
    Route::post('/', [BookingsController::class, 'store'])->name('store');
    Route::get('{booking}', [BookingsController::class, 'show'])->whereNumber('booking')->name('show');
    Route::get('{booking}/edit', [BookingsController::class, 'edit'])->whereNumber('booking')->name('edit');
    Route::put('{booking}', [BookingsController::class, 'update'])->whereNumber('booking')->name('update');
    Route::delete('{booking}', [BookingsController::class, 'destroy'])->whereNumber('booking')->name('destroy');
    // Documents (ADR-0053); the two upload routes accept a larger body (LimitRequests).
    Route::post('{booking}/documents', [BookingDocumentsController::class, 'store'])->whereNumber('booking')->name('documents.store');
    Route::get('{booking}/documents/{document}', [BookingDocumentsController::class, 'download'])->whereNumber(['booking', 'document'])->name('documents.download');
    Route::put('{booking}/documents/{document}', [BookingDocumentsController::class, 'update'])->whereNumber(['booking', 'document'])->name('documents.update');
    Route::post('{booking}/documents/{document}/file', [BookingDocumentsController::class, 'replace'])->whereNumber(['booking', 'document'])->name('documents.replace');
    Route::delete('{booking}/documents/{document}', [BookingDocumentsController::class, 'destroy'])->whereNumber(['booking', 'document'])->name('documents.destroy');
});
