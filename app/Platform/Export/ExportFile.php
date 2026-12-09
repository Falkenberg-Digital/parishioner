<?php

declare(strict_types=1);

namespace App\Platform\Export;

use DateTimeImmutable;

/** An export made in the background, as its account sees it (ADR-0103 items 6 and 7). */
final readonly class ExportFile
{
    public const string QUEUED = 'queued';

    public const string READY = 'ready';

    public const string FAILED = 'failed';

    public function __construct(
        public int $id,
        public int $account,
        public string $kind,
        public string $title,
        public string $format,
        public string $state,
        public ?string $fileName,
        public ?string $contentType,
        public int $rows,
        public int $bytes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $downloadedAt,
    ) {}
}
