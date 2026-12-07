<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** Who sees a saved list (FR-LST-019, ADR-0079 item 2). */
#[CatalogEnumeration('List visibility')]
enum ListVisibility: string
{
    case AllUsers = 'all_users';
    case Private = 'private';
    case AdministratorsOnly = 'administrators_only';
}
