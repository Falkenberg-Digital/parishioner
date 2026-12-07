<?php

declare(strict_types=1);

use App\Adapters\Http\Administration\PersonalPagesController;
use App\Adapters\Http\PersonalPages\PersonalPageController;
use App\Adapters\Http\Settings\PersonalPageController as OwnPersonalPageController;
use Illuminate\Support\Facades\Route;

// The personal page a token opens (ADR-0084 item 1): read-only, without a session, throttled per address.
Route::middleware(['throttle:30,1'])->group(function (): void {
    Route::get('personal/{token}', [PersonalPageController::class, 'show'])->where('token', '[A-Za-z0-9_-]{1,100}')->name('personal.show');
});

// The address of the account's own person (ADR-0084 item 2).
Route::middleware(['auth'])->group(function (): void {
    Route::get('settings/personal-page', [OwnPersonalPageController::class, 'edit'])->name('personal-page.edit');
    Route::post('settings/personal-page', [OwnPersonalPageController::class, 'store'])->name('personal-page.store');
    Route::delete('settings/personal-page', [OwnPersonalPageController::class, 'destroy'])->name('personal-page.destroy');
});

// The addresses of everybody, for holders of administer tenant (ADR-0034 item 4, ADR-0084 item 2).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.personal-pages.')->group(function (): void {
    Route::get('personal-pages', [PersonalPagesController::class, 'index'])->name('index');
    Route::post('personal-pages', [PersonalPagesController::class, 'store'])->name('store');
    Route::put('personal-pages/lifetime', [PersonalPagesController::class, 'lifetime'])->name('lifetime');
    Route::delete('personal-pages/{person}', [PersonalPagesController::class, 'destroy'])->whereNumber('person')->name('destroy');
});
