<?php

declare(strict_types=1);

use App\Adapters\Http\Lists\ListExportsController;
use App\Adapters\Http\Lists\ListFeedsController;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Lists\SearchController;
use App\Adapters\Http\Search\QuickSearchController;
use Illuminate\Support\Facades\Route;

// The quick search over every kind of content, and behind it the criteria search (ADR-0082,
// ADR-0078): each one page whose address is the search, for every signed-in account.
Route::middleware(['auth'])->group(function (): void {
    Route::get('search', [QuickSearchController::class, 'index'])->name('search.index');
    Route::get('search/advanced', [SearchController::class, 'index'])->name('search.advanced');
});

// Saved lists: every signed-in account sees the catalogue; the Lists module decides who sees and changes which list (ADR-0079).
Route::middleware(['auth'])->prefix('lists')->name('lists.')->group(function (): void {
    Route::get('/', [ListsController::class, 'index'])->name('index');
    Route::get('create', [ListsController::class, 'create'])->name('create');
    Route::post('/', [ListsController::class, 'store'])->name('store');
    Route::post('bulk', [ListsController::class, 'bulk'])->name('bulk');
    Route::get('{list}', [ListsController::class, 'show'])->whereNumber('list')->name('show');
    Route::get('{list}/edit', [ListsController::class, 'edit'])->whereNumber('list')->name('edit');
    Route::put('{list}', [ListsController::class, 'update'])->whereNumber('list')->name('update');
    Route::delete('{list}', [ListsController::class, 'destroy'])->whereNumber('list')->name('destroy');
    Route::post('{list}/duplicate', [ListsController::class, 'duplicate'])->whereNumber('list')->name('duplicate');
    // What the signed-in account marks, and what only some may set (ADR-0079 items 5, 6 and 8).
    Route::post('{list}/mark', [ListsController::class, 'mark'])->whereNumber('list')->name('mark');
    Route::put('{list}/columns', [ListsController::class, 'columns'])->whereNumber('list')->name('columns');
    Route::post('{list}/state', [ListsController::class, 'state'])->whereNumber('list')->name('state');
    // Calendar feeds of the list (FR-LST-037, ADR-0102 item 3).
    Route::get('{list}/feeds', [ListFeedsController::class, 'index'])->whereNumber('list')->name('feeds.index');
    Route::post('{list}/feeds', [ListFeedsController::class, 'store'])->whereNumber('list')->name('feeds.store');
    Route::delete('{list}/feeds/{accessToken}', [ListFeedsController::class, 'destroy'])->whereNumber(['list', 'accessToken'])->name('feeds.destroy');
    // File exports of the list (FR-LST-061, ADR-0103).
    Route::get('{list}/export', [ListExportsController::class, 'create'])->whereNumber('list')->name('export.create');
    Route::post('{list}/export', [ListExportsController::class, 'store'])->whereNumber('list')->name('export.store');
});

// The account's exports made in the background, kept for the tenant's period (INT-EXP-020, ADR-0103 items 6 and 7).
Route::middleware(['auth'])->prefix('exports')->name('exports.')->group(function (): void {
    Route::get('/', [ListExportsController::class, 'index'])->name('index');
    Route::get('{file}', [ListExportsController::class, 'show'])->whereNumber('file')->name('show');
    Route::delete('{file}', [ListExportsController::class, 'destroy'])->whereNumber('file')->name('destroy');
});
