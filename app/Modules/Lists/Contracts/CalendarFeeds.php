<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\IssuedToken;

/**
 * Calendar feeds of saved lists (FR-LST-037, INT-CAL-002, INT-CAL-011 to INT-CAL-013, INT-CAL-019,
 * INT-CAL-021, ADR-0102): a feed is a feed token of its account for one list and one format.
 */
interface CalendarFeeds
{
    /** Bookings a feed holds at most. */
    public const int MAX_ENTRIES = 2000;

    /** Days before the request from which a feed holds the list's bookings. */
    public const int PAST_DAYS = 31;

    /** A new feed of the reader for a list they see that has a definition, or null; the label names it in their token list. */
    public function subscribe(ListReader $reader, int $list, FeedFormat $format, string $label): ?IssuedToken;

    /** @return list<CalendarFeed> the reader's feeds that were not revoked, of one list or of all, newest first */
    public function feeds(ListReader $reader, ?int $list = null): array;

    /** Ends one of the reader's feeds; false when it is not one of theirs or already ended. */
    public function end(ListReader $reader, int $token): bool;

    /** The working feed an address opens, or null; counts the request on its token (INT-CAL-025). */
    public function open(string $token): ?FeedAccess;

    /** What the feed selects now, read with its account's rights (INT-CAL-021). */
    public function select(FeedAccess $feed): FeedSelection;
}
