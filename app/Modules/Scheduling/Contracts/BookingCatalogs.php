<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The role, service, block reason and rental status catalogs of the current tenant (FR-ADM-021,
 * FR-EVT-043, FR-EVT-044, FR-BKG-026, FR-BKG-029, ADR-0049, ADR-0057). The first read gives a new tenant the shipped defaults. Lists come in display order.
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

    /** Adds a block reason, a rental status, a print channel or an advertising channel (ADR-0098). */
    public function addEntry(CatalogKind $kind, string $name): int|CatalogProblem;

    /**
     * Adds a publication area; a parent is an active area of the same layer that has no parent itself
     * (ADR-0063 item 2).
     */
    public function addArea(string $name, AreaLayer $layer, ?int $parent): int|CatalogProblem;

    public function rename(CatalogKind $kind, int $id, string $name): ?CatalogProblem;

    public function setCarries(int $service, ServiceCarries $carries): void;

    /** Refuses to deactivate the rental status released for invoicing (ADR-0057 item 4). */
    public function setActive(CatalogKind $kind, int $id, bool $active): ?CatalogProblem;

    /** Moves an entry one place earlier (-1) or later (1). */
    public function move(CatalogKind $kind, int $id, int $step): void;
}
