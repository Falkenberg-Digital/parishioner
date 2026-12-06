<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A role or a service (ADR-0049). A shipped default has a key and, until it is renamed, no name of
 * its own: it shows as the interface text `catalogs.default.<kind>.<key>`. Only a service carries
 * something.
 */
final readonly class CatalogEntry
{
    public function __construct(
        public int $id,
        public CatalogKind $kind,
        public ?string $key,
        public ?string $name,
        public bool $active,
        public ?ServiceCarries $carries = null,
    ) {}

    /** The interface text of the entry's default name, when it has no name of its own. */
    public function defaultLabel(): ?string
    {
        return $this->name === null && $this->key !== null ? 'catalogs.default.'.$this->kind->value.'.'.$this->key : null;
    }
}
