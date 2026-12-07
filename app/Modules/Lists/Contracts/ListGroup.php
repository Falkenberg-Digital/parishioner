<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * A group under which saved lists are filed (FR-LST-025, FR-ADM-020). A shipped group that was never
 * renamed has no name of its own and shows the text of its default in each reader's language.
 */
final readonly class ListGroup
{
    public function __construct(
        public int $id,
        public ?ListGroupDefault $default,
        public ?string $name,
        public bool $active,
    ) {}
}
