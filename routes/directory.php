<?php

declare(strict_types=1);

use App\Adapters\Http\Administration\PersonGroupsController;
use App\Adapters\Http\Administration\StaffGroupsController;
use App\Adapters\Http\Directory\DirectoryController;
use App\Adapters\Http\Settings\ContactController;
use Illuminate\Support\Facades\Route;

// The directory (ADR-0092): every signed-in account reads it; only the directory permission changes it.
Route::middleware(['auth'])->group(function (): void {
    Route::get('people', [DirectoryController::class, 'index'])->name('people.index');
    Route::post('people/narrow', [DirectoryController::class, 'narrow'])->name('people.narrow');
    Route::get('people/{person}', [DirectoryController::class, 'show'])->whereNumber('person')->name('people.show');

    // A person keeps their own contact details (FR-DIR-025).
    Route::get('settings/contact', [ContactController::class, 'edit'])->name('contact.edit');
    Route::put('settings/contact', [ContactController::class, 'update'])->name('contact.update');
});

Route::middleware(['auth', 'can:people.maintain'])->group(function (): void {
    Route::get('people/create', [DirectoryController::class, 'create'])->name('people.create');
    Route::post('people', [DirectoryController::class, 'store'])->name('people.store');
    Route::get('people/{person}/edit', [DirectoryController::class, 'edit'])->whereNumber('person')->name('people.edit');
    Route::put('people/{person}', [DirectoryController::class, 'update'])->whereNumber('person')->name('people.update');
    Route::put('people/{person}/archived', [DirectoryController::class, 'archive'])->whereNumber('person')->name('people.archive');
});

// The person groups and the template of new parishes, for holders of administer tenant (FR-DIR-011, FR-ADM-024).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.person-groups.')->group(function (): void {
    Route::get('person-groups', [PersonGroupsController::class, 'index'])->name('index');
    Route::post('person-groups', [PersonGroupsController::class, 'store'])->name('store');
    Route::patch('person-groups/{group}', [PersonGroupsController::class, 'update'])->whereNumber('group')->name('update');
    Route::put('person-groups/{group}/active', [PersonGroupsController::class, 'activate'])->whereNumber('group')->name('activate');
    Route::post('person-groups/{group}/move', [PersonGroupsController::class, 'move'])->whereNumber('group')->name('move');
    Route::delete('person-groups/{group}', [PersonGroupsController::class, 'destroy'])->whereNumber('group')->name('destroy');
    Route::post('person-group-template', [PersonGroupsController::class, 'storeTemplate'])->name('template.store');
    Route::patch('person-group-template/{entry}', [PersonGroupsController::class, 'updateTemplate'])->whereNumber('entry')->name('template.update');
    Route::post('person-group-template/{entry}/move', [PersonGroupsController::class, 'moveTemplate'])->whereNumber('entry')->name('template.move');
    Route::delete('person-group-template/{entry}', [PersonGroupsController::class, 'destroyTemplate'])->whereNumber('entry')->name('template.destroy');
});

// The staff groups with their members and keepers, and the absence types (FR-ADM-022, FR-ADM-023, ADR-0093).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.staff-groups.')->group(function (): void {
    Route::get('staff-groups', [StaffGroupsController::class, 'index'])->name('index');
    Route::put('staff-groups/{group}/members', [StaffGroupsController::class, 'members'])->whereNumber('group')->name('members');
    Route::put('staff-groups/{group}/keepers', [StaffGroupsController::class, 'keepers'])->whereNumber('group')->name('keepers');
    Route::post('{kind}', [StaffGroupsController::class, 'store'])->whereIn('kind', ['staff-groups', 'absence-types'])->name('store');
    Route::patch('{kind}/{entry}', [StaffGroupsController::class, 'update'])->whereIn('kind', ['staff-groups', 'absence-types'])->whereNumber('entry')->name('update');
    Route::put('{kind}/{entry}/active', [StaffGroupsController::class, 'activate'])->whereIn('kind', ['staff-groups', 'absence-types'])->whereNumber('entry')->name('activate');
    Route::post('{kind}/{entry}/move', [StaffGroupsController::class, 'move'])->whereIn('kind', ['staff-groups', 'absence-types'])->whereNumber('entry')->name('move');
    Route::delete('{kind}/{entry}', [StaffGroupsController::class, 'destroy'])->whereIn('kind', ['staff-groups', 'absence-types'])->whereNumber('entry')->name('destroy');
});
