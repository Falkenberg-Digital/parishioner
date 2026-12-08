<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** What a user enters for a saved list (FR-LST-001, ADR-0079 item 1), with the print channel it is filed under (FR-PUB-054, ADR-0098 item 7). */
final readonly class ListDetails
{
    public function __construct(
        public string $name,
        public ?string $description,
        public ?int $group,
        public ListVisibility $visibility,
        public ListDefinition $definition,
        public ?int $printChannel = null,
    ) {}
}
