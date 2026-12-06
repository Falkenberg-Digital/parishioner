<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The roles and services every tenant starts with (FR-EVT-043, FR-EVT-044, ADR-0049 items 2 and 4),
 * by their stable keys, in the order they are shipped.
 */
final class CatalogDefaults
{
    /** @var list<string> */
    public const array ROLES = ['reader', 'sacristan', 'organist', 'altar_server', 'childcare_person', 'catering_contact', 'collection_responsible'];

    /** @var array<string, string> each service to what it carries */
    public const array SERVICES = ['catering' => 'person', 'childcare' => 'team', 'collection' => 'person'];

    /**
     * Whether a name is already taken by another, ignoring case (ADR-0049 item 3).
     *
     * @param  list<string>  $others
     */
    public static function taken(string $name, array $others): bool
    {
        $folded = mb_strtolower($name);
        foreach ($others as $other) {
            if (mb_strtolower($other) === $folded) {
                return true;
            }
        }

        return false;
    }
}
