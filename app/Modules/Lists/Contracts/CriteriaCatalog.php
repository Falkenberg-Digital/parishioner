<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Scheduling\Contracts\BookingKind;
use InvalidArgumentException;

/**
 * The criteria catalog of the current tenant (FR-SRC-001, FR-ADM-019, ADR-0076): the shipped
 * attributes with what the tenant changed. It is the single source of criteria for ad-hoc search and
 * for list definitions.
 */
interface CriteriaCatalog
{
    /**
     * The optional modules the tenant has on, whose attributes the catalog offers (ADR-0104 item 3).
     *
     * @return list<string>
     */
    public function modules(): array;

    /** The length limit of a label a tenant gives an entry. */
    public const int LABEL_LENGTH = 100;

    /**
     * Every entry, deactivated ones included, in the order of the shipped catalog.
     *
     * @return list<Criterion>
     */
    public function entries(): array;

    /**
     * The entries offered for a new criterion of a search or a list over these kinds: active ones
     * that apply to at least one of the kinds (FR-SRC-007, FR-SRC-012 criterion 1).
     *
     * @param  list<BookingKind>  $kinds
     * @return list<Criterion>
     */
    public function offered(array $kinds): array;

    /**
     * What a stored criterion means: the entry of that name with every operator of its type and the
     * shipped kinds, whether or not the tenant still offers it (FR-SRC-013); null for a name that is
     * not shipped.
     */
    public function meaning(string $name): ?Criterion;

    /**
     * Narrows the operators and the kinds of an entry to the given ones (FR-SRC-012).
     *
     * @param  list<string>  $operators
     * @param  list<string>  $kinds
     *
     * @throws InvalidArgumentException when there is no such entry
     */
    public function change(int $id, array $operators, array $kinds): ?CriteriaProblem;

    /**
     * Deactivates or reactivates an entry; stored definitions keep working (FR-SRC-013).
     *
     * @throws InvalidArgumentException when there is no such entry
     */
    public function setActive(int $id, bool $active): void;
}
