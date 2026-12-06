<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use Closure;

/**
 * A field of a module whose user-entered text may carry translations (ADR-0060 item 5): its entity
 * type, its name, its length limit and how to read the current originals, by entity id. A shipped
 * default without an original of its own reads as null.
 */
final readonly class TranslatableField
{
    /** @param Closure(): array<int, ?string> $originals */
    public function __construct(
        public string $type,
        public string $field,
        public int $length,
        public Closure $originals,
    ) {}

    /** @return array<int, ?string> */
    public function originals(): array
    {
        return ($this->originals)();
    }
}
