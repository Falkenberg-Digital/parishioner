<?php

declare(strict_types=1);

use App\Adapters\Http\Administration\InfoMonitorsController;
use App\Adapters\Interfaces\InfoMonitor\InfoMonitorController;
use Illuminate\Support\Facades\Route;

// The screen an info monitor address opens (ADR-0100 item 13, ADR-0101): read-only, without a
// session, throttled per address like a personal page.
Route::middleware(['throttle:30,1'])->group(function (): void {
    Route::get('monitor/{token}', [InfoMonitorController::class, 'show'])->where('token', '[A-Za-z0-9_-]{1,100}')->name('monitor.show');
});

// The addresses, issued and revoked by the tenant administrator (ADR-0101 item 3).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.info-monitors.')->group(function (): void {
    Route::get('info-monitors', [InfoMonitorsController::class, 'index'])->name('index');
    Route::post('info-monitors', [InfoMonitorsController::class, 'store'])->name('store');
    Route::delete('info-monitors/{list}', [InfoMonitorsController::class, 'destroy'])->whereNumber('list')->name('destroy');
});
