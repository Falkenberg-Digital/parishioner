<?php

declare(strict_types=1);

use App\Adapters\Http\Notices\InboxController;
use App\Adapters\Http\Notices\ReleaseNotesController;
use App\Adapters\Http\Settings\NoticeSettingsController;
use Illuminate\Support\Facades\Route;

// The message inbox, the settings of notices and the release notes (ADR-0096): every account's own.
Route::middleware(['auth'])->group(function (): void {
    Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::post('inbox/rebuild', [InboxController::class, 'rebuild'])->middleware('throttle:6,1')->name('inbox.rebuild');
    Route::get('inbox/{notice}', [InboxController::class, 'show'])->whereNumber('notice')->name('inbox.show');
    Route::delete('inbox/{notice}', [InboxController::class, 'destroy'])->whereNumber('notice')->name('inbox.destroy');
    Route::delete('inbox/bookings/{booking}', [InboxController::class, 'destroyBooking'])->whereNumber('booking')->name('inbox.destroy-booking');

    Route::get('settings/notices', [NoticeSettingsController::class, 'edit'])->name('notice-settings.edit');
    Route::put('settings/notices', [NoticeSettingsController::class, 'update'])->name('notice-settings.update');

    Route::get('release-notes', [ReleaseNotesController::class, 'index'])->name('release-notes.index');
    Route::get('release-notes/{key}', [ReleaseNotesController::class, 'show'])->where('key', '[a-z_]{1,40}')->name('release-notes.show');
});
