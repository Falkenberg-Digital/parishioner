<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The standard person groups of every parish (FR-DIR-011, the parish part of the catalog's person
 * group defaults), in their order: the template a parish receives until an administrator changes it.
 */
enum ParishPersonGroup: string
{
    case Sacristan = 'sacristan';
    case Office = 'office';
    case Catechists = 'catechists';
    case Readers = 'readers';
    case AltarServers = 'altar_servers';
    case Music = 'music';
    case Facilities = 'facilities';
    case OtherContacts = 'other_contacts';
}
