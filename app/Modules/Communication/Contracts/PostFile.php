<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** A stored file of a post, for serving (FR-PUB-004, ADR-0099 item 8). */
final readonly class PostFile
{
    public function __construct(
        public string $content,
        public string $mimeType,
        public string $name,
    ) {}
}
