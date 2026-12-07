<?php

declare(strict_types=1);

use App\Adapters\Http\Bookings\ApprovalsController;
use App\Adapters\Http\Bookings\BookingDocumentsController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Bookings\BookingViewsController;
use App\Adapters\Http\Bookings\SeriesController;
use App\Adapters\Http\Lists\MainListController;
use Illuminate\Support\Facades\Route;

// The booking record: every signed-in account sees bookings; the Scheduling module decides who creates, edits and deletes (ADR-0051).
Route::middleware(['auth'])->prefix('bookings')->name('bookings.')->group(function (): void {
    // The booking list is the result view of the reader's main list (ADR-0081).
    Route::get('/', [MainListController::class, 'index'])->name('index');
    Route::get('create', [BookingsController::class, 'create'])->name('create');
    Route::post('/', [BookingsController::class, 'store'])->name('store');
    Route::get('{booking}', [BookingsController::class, 'show'])->whereNumber('booking')->name('show');
    Route::get('{booking}/edit', [BookingsController::class, 'edit'])->whereNumber('booking')->name('edit');
    Route::get('{booking}/duplicate', [BookingsController::class, 'duplicate'])->whereNumber('booking')->name('duplicate');
    Route::put('{booking}', [BookingsController::class, 'update'])->whereNumber('booking')->name('update');
    Route::delete('{booking}', [BookingsController::class, 'destroy'])->whereNumber('booking')->name('destroy');
    // Availability, print view and calendar export of one booking, each at its own address (ADR-0061).
    Route::get('{booking}/availability', [BookingViewsController::class, 'availability'])->whereNumber('booking')->name('availability');
    Route::get('{booking}/print', [BookingViewsController::class, 'print'])->whereNumber('booking')->name('print');
    Route::get('{booking}/calendar.ics', [BookingViewsController::class, 'calendar'])->whereNumber('booking')->name('calendar');
    // Documents (ADR-0053); the two upload routes accept a larger body (LimitRequests).
    Route::post('{booking}/documents', [BookingDocumentsController::class, 'store'])->whereNumber('booking')->name('documents.store');
    Route::get('{booking}/documents/{document}', [BookingDocumentsController::class, 'download'])->whereNumber(['booking', 'document'])->name('documents.download');
    Route::put('{booking}/documents/{document}', [BookingDocumentsController::class, 'update'])->whereNumber(['booking', 'document'])->name('documents.update');
    Route::post('{booking}/documents/{document}/file', [BookingDocumentsController::class, 'replace'])->whereNumber(['booking', 'document'])->name('documents.replace');
    Route::delete('{booking}/documents/{document}', [BookingDocumentsController::class, 'destroy'])->whereNumber(['booking', 'document'])->name('documents.destroy');
    // Recurring series and detaching an occurrence (ADR-0058).
    Route::get('{booking}/series/create', [SeriesController::class, 'create'])->whereNumber('booking')->name('series.create');
    Route::post('{booking}/series', [SeriesController::class, 'store'])->whereNumber('booking')->name('series.store');
    Route::post('{booking}/detach', [SeriesController::class, 'detach'])->whereNumber('booking')->name('detach');
    // Approval of the rooms or the equipment (ADR-0056).
    Route::post('{booking}/approvals/{group}', [ApprovalsController::class, 'decide'])->whereNumber('booking')->whereIn('group', ['rooms', 'equipment'])->name('approvals.decide');
});

// A series at its own address, with adding dates and cancelling its future (ADR-0058 items 8, 10 and 11).
Route::middleware(['auth'])->prefix('series')->name('series.')->group(function (): void {
    Route::get('{series}', [SeriesController::class, 'show'])->whereNumber('series')->name('show');
    Route::post('{series}/dates', [SeriesController::class, 'extend'])->whereNumber('series')->name('extend');
    Route::post('{series}/cancel', [SeriesController::class, 'cancel'])->whereNumber('series')->name('cancel');
});

// The approval queue of an account that may approve rooms or equipment (ADR-0056 item 6).
Route::middleware(['auth'])->get('approvals', [ApprovalsController::class, 'index'])->name('approvals.index');
