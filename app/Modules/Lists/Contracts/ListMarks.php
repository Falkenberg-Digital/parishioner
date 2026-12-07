<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * What an account marks of the saved lists (FR-LST-021 to FR-LST-023, FR-LST-063, ADR-0079 item 6). A mark
 * belongs to the account, not to the list, and is only answered while the reader may see the list.
 */
interface ListMarks
{
    /** @return list<int> the reader's favourites among the lists they may see, in the order of `SavedLists::visible` */
    public function favourites(ListReader $reader): array;

    /** Answers false when the reader may not see the list. */
    public function setFavourite(ListReader $reader, int $list, bool $favourite): bool;

    /** The reader's main list, or null when they chose none or may no longer see it. */
    public function mainList(ListReader $reader): ?int;

    /** Answers false when the reader may not see the list; null takes the choice back. */
    public function setMainList(ListReader $reader, ?int $list): bool;

    public function weeklyAgenda(ListReader $reader): WeeklyAgenda;

    /** Answers false for an unknown choice or a list the reader may not see. */
    public function setWeeklyAgenda(ListReader $reader, WeeklyAgenda $agenda): bool;

    /**
     * The columns the reader chose for a list instead of the list's own (FR-LST-063, ADR-0080
     * item 13): the names of the attributes in their order, or null without a choice or for a list
     * the reader may not see.
     *
     * @return ?list<string>
     */
    public function columns(ListReader $reader, int $list): ?array;

    /**
     * Keeps the reader's columns of a list; null takes the choice back. Answers false when the
     * reader may not see the list, or when the columns are none, more than a list may have, named
     * twice or not attributes that can be a column.
     *
     * @param  ?list<string>  $columns
     */
    public function setColumns(ListReader $reader, int $list, ?array $columns): bool;
}
