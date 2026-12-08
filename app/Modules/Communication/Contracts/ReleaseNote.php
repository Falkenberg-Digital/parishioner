<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * One release note of the product (FR-NTF-026, ADR-0096 item 14): its day, the key of its title,
 * summary and details in the translations, and whether the reading account has not yet seen it.
 */
final readonly class ReleaseNote
{
    public function __construct(
        public string $key,
        public string $date,
        public bool $new,
    ) {}
}
