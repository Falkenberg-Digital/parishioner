<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The role and service catalogs of the current tenant (FR-ADM-021, FR-EVT-043, FR-EVT-044,
 * ADR-0049). The first read gives a new tenant the shipped defaults. Lists come in display order.
 * Every change is audited; a method that names an entry that does not exist throws
 * InvalidArgumentException.
 */
interface BookingCatalogs
{
    public const int NAME_LENGTH = 100;

    /** @return list<CatalogEntry> */
    public function entries(CatalogKind $kind): array;

    public function addRole(string $name): int|CatalogProblem;

    public function addService(string $name, ServiceCarries $carries): int|CatalogProblem;

    public function rename(CatalogKind $kind, int $id, string $name): ?CatalogProblem;

    public function setCarries(int $service, ServiceCarries $carries): void;

    public function setActive(CatalogKind $kind, int $id, bool $active): void;

    /** Moves an entry one place earlier (-1) or later (1). */
    public function move(CatalogKind $kind, int $id, int $step): void;
}
