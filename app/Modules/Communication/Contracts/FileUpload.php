<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** A file uploaded for a file block, stored as it came (FR-PUB-022, ADR-0099 item 9). */
final readonly class FileUpload
{
    public function __construct(
        public string $path,
        public string $fileName,
    ) {}
}
