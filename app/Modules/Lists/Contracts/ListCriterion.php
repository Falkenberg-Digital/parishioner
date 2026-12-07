<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * One row of a list definition (FR-LST-004, ADR-0077 item 1): an attribute of the criteria catalog
 * by its name, an operator, its values, and how the row joins the one before it.
 */
final readonly class ListCriterion
{
    /** As a value of an attribute that names persons: the person who reads the list (ADR-0079 item 4). */
    public const string READER = 'me';

    /**
     * @param  list<int|string>  $values  none, one, two for a range, or a set, as the operator takes them
     * @param  ?int  $role  the role an assignment is limited to, for `role_assignment` only
     */
    public function __construct(
        public string $attribute,
        public Operator $operator,
        public array $values = [],
        public Linkage $linkage = Linkage::And,
        public ?int $role = null,
    ) {}
}
