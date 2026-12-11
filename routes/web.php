<?php

declare(strict_types=1);

use App\Adapters\Http\Auth\InvitationController;
use App\Adapters\Http\Home\DashboardController;
use App\Adapters\Http\Home\HomeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    // The home address resolves the account's start page on every visit (ADR-0097 item 3, ADR-0108).
    Route::get('/', HomeController::class)->name('home');
    // The dashboard shows the key figures of the moment for every account (ADR-0108).
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

// The link of an invitation (ADR-0037 item 4): for people without a session, throttled per address.
Route::middleware(['guest', 'throttle:20,1'])->group(function (): void {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->where('token', '[A-Za-z0-9_-]{1,100}')->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'accept'])->where('token', '[A-Za-z0-9_-]{1,100}')->name('invitation.accept');
});

// The design gallery renders every design system component for the axe checks of the end-to-end
// suite (guardrail U6, ADR-0005). It never exists in production.
if (app()->environment(['local', 'testing'])) {
    Route::inertia('dev/design-gallery', 'dev/DesignGallery')->name('dev.design-gallery');
}

require __DIR__.'/settings.php';
require __DIR__.'/administration.php';
require __DIR__.'/resources.php';
require __DIR__.'/bookings.php';
require __DIR__.'/lists.php';
require __DIR__.'/traffic-lights.php';
require __DIR__.'/personal-pages.php';
require __DIR__.'/info-monitors.php';
require __DIR__.'/calendar.php';
require __DIR__.'/directory.php';
require __DIR__.'/absences.php';
require __DIR__.'/notices.php';
require __DIR__.'/posts.php';
require __DIR__.'/registrations.php';
require __DIR__.'/previews.php';
