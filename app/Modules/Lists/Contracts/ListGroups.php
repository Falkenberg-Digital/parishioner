<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use InvalidArgumentException;

/**
 * The list groups of the current tenant (FR-ADM-020, ADR-0076 item 10), in their stored order. Every
 * change is audited.
 */
interface ListGroups
{
    public const int NAME_LENGTH = 100;

    /** @return list<ListGroup> every group, deactivated ones included, in display order */
    public function groups(): array;

    /** Adds a group after the others and answers its id. */
    public function add(string $name): int|ListGroupProblem;

    /** @throws InvalidArgumentException when there is no such group */
    public function rename(int $id, string $name): ?ListGroupProblem;

    /** @throws InvalidArgumentException when there is no such group */
    public function setActive(int $id, bool $active): ?ListGroupProblem;

    /**
     * Moves a group one place up (-1) or down (1).
     *
     * @throws InvalidArgumentException when there is no such group
     */
    public function move(int $id, int $step): void;
}
