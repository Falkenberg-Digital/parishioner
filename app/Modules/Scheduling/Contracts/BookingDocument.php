<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * A file attached to a booking (FR-EVT-022, ADR-0053 item 1). The label is null when the file name
 * shows; instants are UTC. Every stored document passed the check before it was stored.
 */
final readonly class BookingDocument
{
    public function __construct(
        public int $id,
        public int $booking,
        public DocumentAudience $audience,
        public ?string $label,
        public string $fileName,
        public DocumentType $type,
        public int $bytes,
        public string $checksum,
        public string $checkedBy,
        public DateTimeImmutable $checkedAt,
        public int $uploadedBy,
        public DateTimeImmutable $uploadedAt,
    ) {}

    /** What the document is called: its label, or its file name. */
    public function title(): string
    {
        return $this->label ?? $this->fileName;
    }
}
