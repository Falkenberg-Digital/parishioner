<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A person group of the directory (FR-DIR-009 to FR-DIR-012): its name, its parent, its parish
 * (none for a group of the whole tenant), its place among its siblings and its counts. The name of
 * a shipped group that nobody renamed is null; its key names the shipped group.
 */
final readonly class PersonGroup
{
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $shipped,
        public ?int $parent,
        public ?int $parish,
        public bool $active,
        public int $members,
        public int $children,
    ) {}
}
