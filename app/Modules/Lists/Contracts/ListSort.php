<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** One sort criterion of a list (FR-LST-014, ADR-0080 item 3): an attribute by its name and the direction. */
final readonly class ListSort
{
    public const int MAX = 3;

    /** The order of a definition that names none. */
    public const string DEFAULT = 'start';

    public function __construct(public string $attribute, public bool $descending = false) {}
}
