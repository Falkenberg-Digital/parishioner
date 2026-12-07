<?php

declare(strict_types=1);

use App\Adapters\Http\Lists\SearchController;
use Illuminate\Support\Facades\Route;

// The ad-hoc search: one page whose address is the search, for every signed-in account (ADR-0078).
Route::middleware(['auth'])->group(function (): void {
    Route::get('search', [SearchController::class, 'index'])->name('search.index');
});
