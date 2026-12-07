<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

/**
 * Where the saved lists and the marks of the accounts are kept. The store knows nothing of
 * visibility; `ListKeeping` decides who sees and changes what.
 */
interface SavedListStore
{
    /**
     * Runs the work in one transaction of the tenant's database.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function transaction(callable $work): mixed;

    /** @return list<StoredList> the built-in lists first, then by identifier */
    public function all(): array;

    /** The list, locked for the transaction when one runs. */
    public function find(int $id): ?StoredList;

    /** @return list<string> the names of the lists, without the one excepted; locked for the transaction */
    public function names(?int $except): array;

    /** @param array<string, bool|int|string|null> $values the columns of the row, without the times */
    public function insert(array $values): int;

    /** @param array<string, bool|int|string|null> $values */
    public function update(int $id, array $values, bool $touch): void;

    public function delete(int $id): void;

    /**
     * Writes the built-in lists that are missing and removes those of parishes that are gone.
     *
     * @param  array<string, ?int>  $wanted  the keys with the parish of each
     */
    public function keepBuiltIn(array $wanted): void;

    /** @return list<int> the accounts that own a list or marked one */
    public function accounts(): array;

    /**
     * Removes the marks and the private lists of the accounts, and leaves their other lists without an owner.
     *
     * @param  list<int>  $accounts
     */
    public function forget(array $accounts): void;

    /** @return list<int> */
    public function favourites(int $account): array;

    public function setFavourite(int $account, int $list, bool $favourite): void;

    /** @return array{main: ?int, weekly: string, weeklyList: ?int} */
    public function preferences(int $account): array;

    /** @param array{main?: ?int, weekly?: string, weeklyList?: ?int} $values */
    public function setPreferences(int $account, array $values): void;

    /** @return ?list<string> the columns the account chose for the list, or null without a choice */
    public function columns(int $account, int $list): ?array;

    /** @param ?list<string> $columns null takes the choice back */
    public function setColumns(int $account, int $list, ?array $columns): void;

    /**
     * The traffic lights of an account by their list (ADR-0083).
     *
     * @return array<int, array{conditions: list<array{from: int, colour: string, label: string}>, hideAtZero: bool}>
     */
    public function lights(int $account): array;

    /** @param ?array{conditions: list<array{from: int, colour: string, label: string}>, hideAtZero: bool} $light null removes it */
    public function setLight(int $account, int $list, ?array $light): void;
}
