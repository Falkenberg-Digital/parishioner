<?php

declare(strict_types=1);

namespace App\Adapters\Http\Home;

use App\Modules\Accounts\Contracts\StartPage;

/** The address of each start page (FR-USR-016, ADR-0097 item 3); null for the home page. */
final class StartPageRoutes
{
    public static function address(StartPage $page): ?string
    {
        return match ($page) {
            StartPage::Default => null,
            StartPage::WeekView => route('calendar.week', absolute: false),
            StartPage::DayView => route('calendar.day', absolute: false),
            StartPage::MainList => route('bookings.index', absolute: false),
            StartPage::MessageInbox => route('inbox.index', absolute: false),
            StartPage::ListCatalogue => route('lists.index', absolute: false),
            StartPage::Directory => route('people.index', absolute: false),
        };
    }
}
