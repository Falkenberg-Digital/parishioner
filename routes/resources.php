<?php

declare(strict_types=1);

use App\Adapters\Http\Resources\ResourcesController;
use Illuminate\Support\Facades\Route;

// The resource catalog: for holders of maintain resources for the whole tenant (ADR-0047 item 12, ADR-0048 item 2).
Route::middleware(['auth', 'can:resources.maintain'])->prefix('resources')->name('resources.')->group(function (): void {
    Route::get('/', [ResourcesController::class, 'index'])->name('index');
    Route::post('buildings', [ResourcesController::class, 'storeBuilding'])->name('buildings.store');
    Route::patch('buildings/{building}', [ResourcesController::class, 'updateBuilding'])->whereNumber('building')->name('buildings.update');
    Route::put('buildings/{building}/active', [ResourcesController::class, 'activateBuilding'])->whereNumber('building')->name('buildings.activate');
    Route::post('buildings/{building}/move', [ResourcesController::class, 'moveBuilding'])->whereNumber('building')->name('buildings.move');
    Route::post('groups', [ResourcesController::class, 'storeGroup'])->name('groups.store');
    Route::patch('groups/{group}', [ResourcesController::class, 'updateGroup'])->whereNumber('group')->name('groups.update');
    Route::put('groups/{group}/active', [ResourcesController::class, 'activateGroup'])->whereNumber('group')->name('groups.activate');
    Route::post('groups/{group}/move', [ResourcesController::class, 'moveGroup'])->whereNumber('group')->name('groups.move');
    Route::post('rooms', [ResourcesController::class, 'storeRoom'])->name('rooms.store');
    Route::patch('rooms/{room}', [ResourcesController::class, 'updateRoom'])->whereNumber('room')->name('rooms.update');
    Route::put('rooms/{room}/active', [ResourcesController::class, 'activateRoom'])->whereNumber('room')->name('rooms.activate');
    Route::post('rooms/{room}/move', [ResourcesController::class, 'moveRoom'])->whereNumber('room')->name('rooms.move');
    Route::post('equipment', [ResourcesController::class, 'storeEquipment'])->name('equipment.store');
    Route::patch('equipment/{equipment}', [ResourcesController::class, 'updateEquipment'])->whereNumber('equipment')->name('equipment.update');
    Route::put('equipment/{equipment}/active', [ResourcesController::class, 'activateEquipment'])->whereNumber('equipment')->name('equipment.activate');
    Route::post('equipment/{equipment}/move', [ResourcesController::class, 'moveEquipment'])->whereNumber('equipment')->name('equipment.move');
    Route::post('couplings', [ResourcesController::class, 'storeCoupling'])->name('couplings.store');
    Route::patch('couplings/{coupling}', [ResourcesController::class, 'updateCoupling'])->whereNumber('coupling')->name('couplings.update');
    Route::delete('couplings/{coupling}', [ResourcesController::class, 'destroyCoupling'])->whereNumber('coupling')->name('couplings.destroy');
});
