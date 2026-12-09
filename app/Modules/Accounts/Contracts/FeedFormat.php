<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The format of a calendar feed (INT-CAL-003, FR-USR-019, ADR-0102 item 2). */
#[CatalogEnumeration('Calendar feed format variants')]
enum FeedFormat: string
{
    case Standard = 'ical_standard';
    case Internal = 'ical_internal';
    case PublicShort = 'ical_public_short';
    case OutlookCompatible = 'ical_outlook_compatible';
    case OccupancyPlan = 'occupancy_plan';
    case OccupancyPlanDefaultTime = 'occupancy_plan_default_time';

    /** Whether the format carries occupied time only (FR-USR-020). */
    public function occupancy(): bool
    {
        return $this === self::OccupancyPlan || $this === self::OccupancyPlanDefaultTime;
    }

    /** Whether the format withholds every unpublished, internal and personal datum (INT-CAL-022). */
    public function public(): bool
    {
        return $this === self::PublicShort || $this->occupancy();
    }

    /** The interface text that names the format. */
    public function label(): string
    {
        return 'feeds.format.'.$this->value;
    }
}
