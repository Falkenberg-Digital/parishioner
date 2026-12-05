<?php

declare(strict_types=1);

use App\Adapters\Http\Release\HealthController;
use App\Adapters\Http\Release\ResetController;
use Illuminate\Support\Facades\Route;

// Addresses for the deploy (ADR-0021). Outside the web middleware: no session, cookie or CSRF.
Route::get('healthz', HealthController::class)->name('release.health');
Route::post('_deploy/reset', ResetController::class)->name('release.reset');
