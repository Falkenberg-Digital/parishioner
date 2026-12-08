<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** Why a post was not saved, naming the block by its index in the draft, from 0 (FR-PUB-023, FR-PUB-024). */
final readonly class BlockRefusal
{
    public function __construct(
        public int $block,
        public PostProblem $problem,
    ) {}
}
