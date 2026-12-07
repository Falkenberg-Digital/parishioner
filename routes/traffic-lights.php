<?php

declare(strict_types=1);

use App\Adapters\Http\Lists\TrafficLightsController;
use Illuminate\Support\Facades\Route;

// The traffic light of the signed-in account on a saved list (ADR-0083): the Lists module decides which list takes one.
Route::middleware(['auth'])->prefix('lists')->name('lists.light.')->group(function (): void {
    Route::put('{list}/traffic-light', [TrafficLightsController::class, 'update'])->whereNumber('list')->name('update');
    Route::delete('{list}/traffic-light', [TrafficLightsController::class, 'destroy'])->whereNumber('list')->name('destroy');
});
