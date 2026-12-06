<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

// The design gallery renders every design system component for the axe checks of the end-to-end
// suite (guardrail U6, ADR-0005). It never exists in production.
if (app()->environment(['local', 'testing'])) {
    Route::inertia('dev/design-gallery', 'dev/DesignGallery')->name('dev.design-gallery');
}

require __DIR__.'/settings.php';
require __DIR__.'/administration.php';
