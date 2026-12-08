<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** A video confirmed by its platform (FR-PUB-023, ADR-0099 item 11). */
final readonly class VideoReference
{
    public const string YOUTUBE = 'youtube';

    public const string VIMEO = 'vimeo';

    public function __construct(
        public string $platform,
        public string $id,
    ) {}
}
