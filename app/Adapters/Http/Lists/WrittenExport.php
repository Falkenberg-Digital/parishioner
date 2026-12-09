<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

/** A written export file in a temporary place, with the name and type it is offered under. */
final readonly class WrittenExport
{
    public function __construct(
        public string $path,
        public string $name,
        public string $contentType,
        public int $rows,
    ) {}
}
