<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The view an account lands on (FR-USR-016, ADR-0097 items 1 and 2). */
#[CatalogEnumeration('Start page')]
enum StartPage: string
{
    /** The tenant's default view; as the tenant's default, the system's home page. */
    case Default = 'default';
    case WeekView = 'week_view';
    case DayView = 'day_view';
    case MainList = 'main_list';
    case MessageInbox = 'message_inbox';
    case ListCatalogue = 'list_catalogue';
    case Directory = 'directory';
}
