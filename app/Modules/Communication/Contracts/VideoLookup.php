<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The port that confirms a video reference while a post is saved (FR-PUB-023, ADR-0099 item 11):
 * the video it stands for, or null when it cannot be resolved. Only the reference leaves the system.
 */
interface VideoLookup
{
    public function resolve(string $reference): ?VideoReference;
}
