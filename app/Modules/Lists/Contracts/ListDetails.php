<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** What a user enters for a saved list (FR-LST-001, ADR-0079 item 1). */
final readonly class ListDetails
{
    public function __construct(
        public string $name,
        public ?string $description,
        public ?int $group,
        public ListVisibility $visibility,
        public ListDefinition $definition,
    ) {}
}
