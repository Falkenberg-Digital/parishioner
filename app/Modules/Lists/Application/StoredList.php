<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use DateTimeImmutable;

/** A row of the saved lists as the store holds it, before anybody's visibility is applied. */
final readonly class StoredList
{
    public function __construct(
        public int $id,
        public ?string $builtInKey,
        public ?int $parish,
        public ?string $name,
        public ?string $description,
        public ?int $group,
        public string $visibility,
        public ?int $owner,
        public ?string $document,
        public bool $hidden,
        public bool $archived,
        public DateTimeImmutable $changedAt,
        public ?int $printChannel = null,
    ) {}
}
