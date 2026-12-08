<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The person groups of the current tenant (FR-DIR-009 to FR-DIR-015, FR-ADM-024, ADR-0092 item 3)
 * and the template a new parish receives. A group lies under a parish or, without one, belongs to
 * the whole tenant; a child lies in the parish of its parent. Every change names the acting account.
 */
interface PersonGroups
{
    public const int NAME_LENGTH = 100;

    /**
     * Every group: parish by parish in the order of the parishes, the groups of the whole tenant
     * first, then each group followed by its children, siblings in their order.
     *
     * @return list<PersonGroup>
     */
    public function all(): array;

    /** @return list<int> the direct members of the group, in no particular order */
    public function members(int $group): array;

    public function add(string $name, ?int $parent, ?int $parish, int $actor): int|GroupProblem;

    /**
     * Renames a group and puts it under another parent, or at the top of its parish.
     *
     * @throws \InvalidArgumentException when there is no such group
     */
    public function change(int $group, string $name, ?int $parent, int $actor): ?GroupProblem;

    /** @throws \InvalidArgumentException when there is no such group */
    public function setActive(int $group, bool $active, int $actor): void;

    /** @throws \InvalidArgumentException when there is no such group */
    public function move(int $group, int $step, int $actor): void;

    /**
     * Removes a group without children; its members stay in the directory (FR-DIR-011).
     *
     * @throws \InvalidArgumentException when there is no such group
     */
    public function remove(int $group, int $actor): ?GroupProblem;

    /**
     * Makes the person a member of exactly these groups (FR-DIR-015).
     *
     * @param  list<int>  $groups
     */
    public function assign(int $person, array $groups, int $actor): ?GroupProblem;

    /** @return list<int> the groups the person is a direct member of */
    public function groupsOf(int $person): array;

    /** @return list<TemplateEntry> the template for new parishes, in its order */
    public function template(): array;

    public function addToTemplate(string $name, int $actor): int|GroupProblem;

    /** @throws \InvalidArgumentException when there is no such entry */
    public function renameInTemplate(int $entry, string $name, int $actor): ?GroupProblem;

    /** @throws \InvalidArgumentException when there is no such entry */
    public function removeFromTemplate(int $entry, int $actor): void;

    /** @throws \InvalidArgumentException when there is no such entry */
    public function moveInTemplate(int $entry, int $step, int $actor): void;
}
