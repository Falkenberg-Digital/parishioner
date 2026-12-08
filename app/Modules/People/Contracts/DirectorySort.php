<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The keys a directory view sorts by (FR-DIR-018); every key breaks ties by family name, given name and number. */
enum DirectorySort: string
{
    case FamilyName = 'last_name';
    case GivenName = 'first_name';
    case Function = 'function';
    case Number = 'number';
}
