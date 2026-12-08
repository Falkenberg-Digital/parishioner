<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * What a post is at a moment, from its status and its period (FR-PUB-009 to FR-PUB-013, ADR-0099
 * item 3): a draft, finished but not yet active, published, or archived (by status or because its
 * period ended).
 */
enum PostState: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';
}
