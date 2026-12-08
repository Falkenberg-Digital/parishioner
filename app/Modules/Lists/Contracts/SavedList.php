<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use DateTimeImmutable;

/**
 * A saved list as a reader meets it (FR-LST-001, ADR-0079 item 1). A built-in list has no name,
 * owner or description of its own; the list of a parish names its parish. A list may be filed
 * under a print channel (FR-PUB-054, ADR-0098 item 7).
 */
final readonly class SavedList
{
    /**
     * @param  ?ListDefinition  $definition  null when the stored document cannot be read
     * @param  bool  $changeable  whether this reader may change, archive and delete it
     */
    public function __construct(
        public int $id,
        public ?BuiltInList $builtIn,
        public ?int $parish,
        public ?string $name,
        public ?string $description,
        public ?int $group,
        public ListVisibility $visibility,
        public ?int $owner,
        public ?ListDefinition $definition,
        public bool $hidden,
        public bool $archived,
        public DateTimeImmutable $changedAt,
        public bool $changeable,
        public ?int $printChannel = null,
    ) {}
}
