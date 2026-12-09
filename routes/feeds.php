<?php

declare(strict_types=1);

use App\Adapters\Interfaces\CalendarFeed\CalendarFeedController;
use Illuminate\Support\Facades\Route;

// Calendar feeds (ADR-0102 item 5): one address per feed token, read without a session.
// `FeedOutput` refuses writes and checks the limits; the token is accepted in this address only.
Route::any('feeds/{token}.ics', [CalendarFeedController::class, 'show'])->where('token', '[A-Za-z0-9_-]{1,100}')->name('feeds.show');
