<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/**
 * The person groups of the whole tenant that every tenant starts with (FR-DIR-012, the catalog's
 * person group defaults), in their order, at the top of the grouped view.
 */
#[CatalogEnumeration('Person group defaults')]
enum TenantPersonGroup: string
{
    case RegionPastoralCare = 'region_pastoral_care';
    case RegionYouthPastoralCare = 'region_youth_pastoral_care';
    case RegionAdministration = 'region_administration';
    case RegionFacilities = 'region_facilities';
    case RegionMusic = 'region_music';
    case RegionSynod = 'region_synod';
    case RegionPartnerships = 'region_partnerships';
    case Placeholder = 'placeholder';
    case Other = 'other';
}
