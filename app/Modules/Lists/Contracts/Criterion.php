<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * An entry of the tenant's criteria catalog (FR-SRC-002, ADR-0076): an attribute of a booking by its
 * name, its type, the operators and the booking kinds the tenant offers it with, and where it stands
 * in the catalog.
 */
final readonly class Criterion
{
    /**
     * @param  list<Operator>  $operators  the operators offered, a part of the shipped ones
     * @param  list<Operator>  $shippedOperators  the operators the attribute takes: its type's set, or fewer
     * @param  list<BookingKind>  $kinds  the kinds it is offered for, a part of the shipped kinds
     * @param  list<BookingKind>  $shippedKinds  the kinds that have the attribute
     * @param  ?string  $reference  the record a reference points to
     * @param  ?list<int|string>  $values  the values of an enumeration the platform fixes; null for another type and for an enumeration that names entries of a catalog of the tenant
     */
    public function __construct(
        public int $id,
        public string $name,
        public CriterionType $type,
        public array $operators,
        public array $shippedOperators,
        public array $kinds,
        public array $shippedKinds,
        public string $section,
        public ?string $reference,
        public bool $active,
        public ?array $values = null,
    ) {}

    /**
     * Whether the entry applies to at least one of the kinds (FR-SRC-007).
     *
     * @param  list<BookingKind>  $kinds
     */
    public function appliesTo(array $kinds): bool
    {
        return array_intersect(self::values($this->kinds), self::values($kinds)) !== [];
    }

    /**
     * @param  list<BookingKind>  $kinds
     * @return list<string>
     */
    private static function values(array $kinds): array
    {
        return array_map(static fn (BookingKind $kind): string => $kind->value, $kinds);
    }
}
