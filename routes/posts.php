<?php

declare(strict_types=1);

use App\Adapters\Http\Posts\PostsController;
use Illuminate\Support\Facades\Route;

// News posts (ADR-0099): every signed-in account reads them; only manage news changes them (FR-PUB-016).
Route::middleware(['auth'])->group(function (): void {
    Route::get('posts', [PostsController::class, 'index'])->name('posts.index');
    Route::get('posts/{post}', [PostsController::class, 'show'])->whereNumber('post')->name('posts.show');
    Route::get('posts/{post}/image', [PostsController::class, 'image'])->whereNumber('post')->name('posts.image');
    Route::get('posts/{post}/files/{file}', [PostsController::class, 'file'])->whereNumber(['post', 'file'])->name('posts.file');
});

Route::middleware(['auth', 'can:news.manage'])->group(function (): void {
    Route::get('posts/create', [PostsController::class, 'create'])->name('posts.create');
    Route::post('posts', [PostsController::class, 'store'])->name('posts.store');
    Route::get('posts/{post}/edit', [PostsController::class, 'edit'])->whereNumber('post')->name('posts.edit');
    Route::put('posts/{post}', [PostsController::class, 'update'])->whereNumber('post')->name('posts.update');
    Route::put('posts/{post}/status', [PostsController::class, 'status'])->whereNumber('post')->name('posts.status');
    Route::post('posts/{post}/duplicate', [PostsController::class, 'duplicate'])->whereNumber('post')->name('posts.duplicate');
    Route::delete('posts/{post}', [PostsController::class, 'destroy'])->whereNumber('post')->name('posts.destroy');
    // The event post of a booking; the controller also checks the right to edit the booking (FR-PUB-041).
    Route::get('bookings/{booking}/event-post', [PostsController::class, 'createEvent'])->whereNumber('booking')->name('posts.event.create');
    Route::post('bookings/{booking}/event-post', [PostsController::class, 'storeEvent'])->whereNumber('booking')->name('posts.event.store');
});
