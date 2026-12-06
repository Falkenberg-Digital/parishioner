<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * The permission set of FR-ADM-006 (ADR-0034 item 1), with maintain resources (ADR-0048 item 1) and delete bookings (ADR-0051 item 3). Each key is stable: it is stored with every
 * grant and named by routes. A permission added here is granted to nobody (NFR-SEC-011).
 */
enum Permission: string
{
    case CreateBookings = 'bookings.create';
    case EditOwnBookings = 'bookings.edit-own';
    case EditAllBookings = 'bookings.edit-all';
    case DeleteBookings = 'bookings.delete';
    case ApproveResources = 'resources.approve';
    case MaintainResources = 'resources.maintain';
    case ManageNews = 'news.manage';
    case AdministerTenant = 'tenant.administer';
    case ViewContactData = 'people.contact-data';

    /** The interface text that names the permission. */
    public function label(): string
    {
        return 'permission.'.$this->value;
    }
}
