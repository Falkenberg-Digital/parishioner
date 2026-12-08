<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The three visibility flags of a person (FR-DIR-004, NFR-PRIV-005), each independent of the others. */
final readonly class Visibility
{
    public function __construct(
        public bool $listInternally = true,
        public bool $listPublicly = false,
        public bool $showOnWebsite = false,
    ) {}

    /** @return array{listInternally: bool, listPublicly: bool, showOnWebsite: bool} */
    public function toArray(): array
    {
        return ['listInternally' => $this->listInternally, 'listPublicly' => $this->listPublicly, 'showOnWebsite' => $this->showOnWebsite];
    }
}
