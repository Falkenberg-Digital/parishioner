<?php

declare(strict_types=1);

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\InvitationsController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use Illuminate\Support\Facades\Route;

// Administration of the tenant: only for holders of administer tenant (ADR-0034 item 4).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('accounts', [AccountsController::class, 'index'])->name('accounts.index');
    Route::get('accounts/{account}', [AccountsController::class, 'show'])->whereNumber('account')->name('accounts.show');
    Route::put('accounts/{account}/permissions', [AccountsController::class, 'updatePermissions'])->whereNumber('account')->name('accounts.permissions');
    Route::post('accounts/{account}/deactivate', [AccountsController::class, 'deactivate'])->whereNumber('account')->name('accounts.deactivate');
    Route::post('accounts/{account}/reactivate', [AccountsController::class, 'reactivate'])->whereNumber('account')->name('accounts.reactivate');
    Route::post('accounts/{account}/password', [AccountsController::class, 'resetPassword'])->whereNumber('account')->name('accounts.password');
    Route::delete('accounts/{account}', [AccountsController::class, 'destroy'])->whereNumber('account')->name('accounts.destroy');
    Route::get('invitations/create', [InvitationsController::class, 'create'])->name('invitations.create');
    Route::post('invitations', [InvitationsController::class, 'store'])->name('invitations.store');
    Route::delete('invitations/{invitation}', [InvitationsController::class, 'withdraw'])->whereNumber('invitation')->name('invitations.withdraw');
    Route::post('invitations/{invitation}/send', [InvitationsController::class, 'sendAgain'])->whereNumber('invitation')->name('invitations.send');
    Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('settings', [RegionalSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [RegionalSettingsController::class, 'update'])->name('settings.update');
    Route::delete('accounts/{account}/sessions', [AccountsController::class, 'endSessions'])->whereNumber('account')->name('accounts.sessions');
});
