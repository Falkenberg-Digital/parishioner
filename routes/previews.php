<?php

declare(strict_types=1);

use App\Adapters\Interfaces\PublicWeb\PreviewController;
use Illuminate\Support\Facades\Route;

// The preview of a record's public representation for its editors (ADR-0105 item 6): behind the
// sign-in, never linked from public output; the controller decides who may open it.
Route::middleware(['auth'])->group(function (): void {
    Route::get('bookings/{booking}/preview', [PreviewController::class, 'booking'])->whereNumber('booking')->name('previews.booking');
    Route::get('posts/{post}/preview', [PreviewController::class, 'post'])->whereNumber('post')->name('previews.post');
});
