<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** One group of the person group template that a new parish receives (FR-ADM-024). */
final readonly class TemplateEntry
{
    public function __construct(public int $id, public ?string $name, public ?string $shipped) {}
}
