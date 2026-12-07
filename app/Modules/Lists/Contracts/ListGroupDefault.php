<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The list groups every tenant starts with, in the order they ship (FR-LST-025, ADR-0076 item 10). */
#[CatalogEnumeration('List group defaults')]
enum ListGroupDefault: string
{
    case AllEntries = 'all_entries';
    case ByTargetGroup = 'by_target_group';
    case ServicesAndDevotions = 'services_and_devotions';
    case EducationAndSpirituality = 'education_and_spirituality';
    case MusicAndCulture = 'music_and_culture';
    case CommunityAndMovement = 'community_and_movement';
    case DiaconiaAndPastoralCare = 'diaconia_and_pastoral_care';
    case RoomUseAndEquipment = 'room_use_and_equipment';
    case Leadership = 'leadership';
    case Organisational = 'organisational';
    case Catering = 'catering';
    case Meetings = 'meetings';
    case Publicity = 'publicity';
    case Communication = 'communication';
    case ForTheWebsite = 'for_the_website';
    case DataMaintenance = 'data_maintenance';
    case OldLists = 'old_lists';
    case Miscellaneous = 'miscellaneous';
    case Troubleshooting = 'troubleshooting';
    /** Where a list without a group, or of a deactivated group, is shown; it stays active. */
    case Other = 'other';
}
