<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * List definitions as documents and their rules (FR-LST-081, FR-SRC-019, FR-SRC-020, ADR-0077
 * items 1, 2 and 5).
 */
interface ListDefinitions
{
    /** The versioned JSON document of a definition; reading it back gives an equal definition. */
    public function write(ListDefinition $definition): string;

    /** The definition of a document, or null when its version or its shape is not known. */
    public function read(string $document): ?ListDefinition;

    /**
     * What keeps a definition from being evaluated; none for a valid one. A stored definition stays
     * valid when the tenant deactivates or narrows an entry of the catalog (FR-SRC-013).
     *
     * @return list<DefinitionProblem>
     */
    public function problems(ListDefinition $definition): array;

    /**
     * What keeps a definition from being run as a search: the problems above, and a row whose entry
     * the tenant does not offer, with its operator, for at least one booking kind of the definition
     * (FR-SRC-007). An entry the tenant deactivated counts as an unknown attribute.
     *
     * @return list<DefinitionProblem>
     */
    public function problemsOfSearching(ListDefinition $definition): array;

    /**
     * What keeps a definition from being saved: the problems above, and a row whose entry the tenant
     * does not offer, with its operator, for every booking kind of the definition (FR-LST-010).
     *
     * @return list<DefinitionProblem>
     */
    public function problemsOfSaving(ListDefinition $definition): array;

    /**
     * The attributes that can be a column of a list, in the order of the catalog, each with whether
     * bookings can be ordered by it (ADR-0080 items 2 and 3).
     *
     * @return array<string, bool>
     */
    public function columns(): array;

    /**
     * The attributes a list can colour its bookings by (FR-LST-017), in the order of the
     * requirement; the list default is not among them.
     *
     * @return list<string>
     */
    public function colours(): array;
}
