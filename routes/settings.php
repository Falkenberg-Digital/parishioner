<?php

declare(strict_types=1);

use App\Adapters\Http\Settings\AccessTokensController;
use App\Adapters\Http\Settings\ExportProfilesController;
use App\Adapters\Http\Settings\ProfileController;
use App\Adapters\Http\Settings\SecurityController;
use App\Adapters\Http\Settings\SessionsController;
use App\Adapters\Http\Settings\StartPageController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('settings/profile/language', [ProfileController::class, 'updateLanguage'])->name('profile.language');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/sessions', [SessionsController::class, 'edit'])->name('sessions.edit');
    Route::delete('settings/sessions', [SessionsController::class, 'destroyOthers'])->name('sessions.destroy-others');
    Route::delete('settings/sessions/{handle}', [SessionsController::class, 'destroy'])
        ->where('handle', '[0-9a-f]{32}')
        ->name('sessions.destroy');

    Route::get('settings/tokens', [AccessTokensController::class, 'edit'])->name('tokens.edit');
    Route::delete('settings/tokens/{accessToken}', [AccessTokensController::class, 'destroy'])
        ->whereNumber('accessToken')
        ->name('tokens.destroy');
    Route::post('settings/tokens/{accessToken}/rotate', [AccessTokensController::class, 'rotate'])
        ->whereNumber('accessToken')
        ->name('tokens.rotate');

    // Export profiles (FR-USR-018, ADR-0102 item 1).
    Route::get('settings/export-profiles', [ExportProfilesController::class, 'edit'])->name('export-profiles.edit');
    Route::post('settings/export-profiles', [ExportProfilesController::class, 'store'])->name('export-profiles.store');
    Route::put('settings/export-profiles/{profile}', [ExportProfilesController::class, 'update'])->whereNumber('profile')->name('export-profiles.update');
    Route::delete('settings/export-profiles/{profile}', [ExportProfilesController::class, 'destroy'])->whereNumber('profile')->name('export-profiles.destroy');

    Route::get('settings/start-page', [StartPageController::class, 'edit'])->name('start-page.edit');
    Route::put('settings/start-page', [StartPageController::class, 'update'])->name('start-page.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
