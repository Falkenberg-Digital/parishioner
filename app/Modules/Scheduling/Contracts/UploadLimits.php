<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The current tenant's limits for uploads (NFR-SEC-029, NFR-SEC-030, ADR-0053 items 2 and 3): the
 * permitted types, the largest file and the largest total, in megabytes of 1,048,576 bytes.
 */
final readonly class UploadLimits
{
    public const int MEGABYTE = 1_048_576;

    /** @param list<DocumentType> $types */
    public function __construct(
        public array $types,
        public int $fileMegabytes,
        public int $tenantMegabytes,
    ) {}

    public function fileBytes(): int
    {
        return $this->fileMegabytes * self::MEGABYTE;
    }

    public function tenantBytes(): int
    {
        return $this->tenantMegabytes * self::MEGABYTE;
    }
}
