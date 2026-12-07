<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The saved lists of the current tenant as one reader may see and change them (FR-LST-019 to
 * FR-LST-031, FR-LST-035, FR-LST-040, ADR-0079). A list the reader may not see is answered as a
 * list that does not exist. Every change is audited.
 */
interface SavedLists
{
    public const int NAME_LENGTH = 100;

    public const int DESCRIPTION_LENGTH = 200;

    /** @return list<SavedList> every list the reader may see, archived ones included, oldest first with the built-in lists in front */
    public function visible(ListReader $reader): array;

    public function find(ListReader $reader, int $id): ?SavedList;

    /** The list a view uses when the reader chose none: "everything current" (FR-LST-022 criterion 3). */
    public function fallback(ListReader $reader): SavedList;

    /** Adds a list owned by the reader and answers its id. */
    public function add(ListReader $reader, ListDetails $details): int|SavedListRefusal;

    public function change(ListReader $reader, int $id, ListDetails $details): ?SavedListRefusal;

    /**
     * Copies a list the reader may see into a private list of theirs (FR-LST-035). The name is made
     * free by a number behind it when it is taken.
     */
    public function duplicate(ListReader $reader, int $id, string $name): int|SavedListRefusal;

    public function delete(ListReader $reader, int $id): ?SavedListProblem;

    public function setArchived(ListReader $reader, int $id, bool $archived): ?SavedListProblem;

    /** Hides a built-in list from readers who do not administer the tenant, or shows it again. */
    public function setHidden(ListReader $reader, int $id, bool $hidden): ?SavedListProblem;

    /** Moves a list to another owner; only an administrator may (FR-LST-027 criterion 3). */
    public function transfer(ListReader $reader, int $id, int $account): ?SavedListProblem;

    /** The name as it would be stored when it is free, otherwise with the first free number behind it. */
    public function freeName(string $wanted): string;
}
