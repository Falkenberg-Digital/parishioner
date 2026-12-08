<?php

declare(strict_types=1);

use App\Adapters\Interfaces\PublicWeb\PublicWebController;
use App\Modules\Communication\Contracts\NewsPosts;
use Illuminate\Support\Facades\Route;

// Public web output, version 1 (ADR-0100): anonymous reads of the published records, without a
// session. Every route takes any method: `PublicOutput` refuses a write with 405, checks the origin
// and the rate, answers a preflight, and sets the validators.
Route::prefix('public/v1')->name('public.')->group(function (): void {
    $id = '[A-Za-z0-9]{20}';
    Route::any('areas', [PublicWebController::class, 'areas'])->name('areas');
    Route::any('areas/{area}/bookings', [PublicWebController::class, 'areaBookings'])->where('area', $id)->name('area-bookings');
    Route::any('areas/{area}/posts', [PublicWebController::class, 'areaPosts'])->where('area', $id)->name('area-posts');
    Route::any('home', [PublicWebController::class, 'home'])->name('home');
    Route::any('bookings/{booking}', [PublicWebController::class, 'booking'])->where('booking', $id)->name('booking');
    Route::any('bookings/{booking}/documents/{document}', [PublicWebController::class, 'document'])->where(['booking' => $id, 'document' => $id])->name('document');
    Route::any('posts/{post}', [PublicWebController::class, 'post'])->where('post', $id)->name('post');
    Route::any('posts/{post}/files/{file}', [PublicWebController::class, 'postFile'])->where(['post' => $id, 'file' => $id])->name('post-file');
    // One address per declared width, so that no route takes a free value (ADR-0100 item 6).
    foreach (NewsPosts::IMAGE_WIDTHS as $width) {
        Route::any("posts/{post}/images/{file}/{$width}", [PublicWebController::class, 'postImage'])->where(['post' => $id, 'file' => $id])->defaults('width', $width)->name("post-image-{$width}");
    }
});
