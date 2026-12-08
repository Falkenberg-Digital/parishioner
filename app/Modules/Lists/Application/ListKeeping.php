<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedListProblem;
use App\Modules\Lists\Contracts\SavedListRefusal;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\WeeklyAgenda;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Lists\Domain\SavedListRules;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Audit\AuditTrail;
use LogicException;

/**
 * The saved lists and what the accounts mark of them (ADR-0079): who sees and changes a list, the
 * built-in lists the system keeps, and the rules of a name. The store holds the rows; nothing here
 * knows the database.
 */
final readonly class ListKeeping implements ListMarks, SavedLists
{
    private const string TYPE = 'saved_list';

    /** "Current": the end is today or later. */
    private const string SINCE = 'today-1';

    public function __construct(
        private SavedListStore $store,
        private ListDefinitions $definitions,
        private ListGroups $groups,
        private Parishes $parishes,
        private Accounts $accounts,
        private BuiltInNames $names,
        private AuditTrail $audit,
        private BookingCatalogs $catalogs,
    ) {}

    public function visible(ListReader $reader): array
    {
        $this->keep();
        $lists = [];
        foreach ($this->store->all() as $stored) {
            if (self::sees($reader, $stored)) {
                $lists[] = $this->shown($reader, $stored);
            }
        }

        return $lists;
    }

    public function find(ListReader $reader, int $id): ?SavedList
    {
        $this->keep();
        $stored = $this->store->find($id);

        return $stored !== null && self::sees($reader, $stored) ? $this->shown($reader, $stored) : null;
    }

    public function fallback(ListReader $reader): SavedList
    {
        $this->keep();
        foreach ($this->store->all() as $stored) {
            if ($stored->builtInKey === BuiltInList::EverythingCurrent->value) {
                return $this->shown($reader, $stored);
            }
        }

        throw new LogicException('The built-in lists are missing.');
    }

    public function add(ListReader $reader, ListDetails $details): int|SavedListRefusal
    {
        $this->keep();

        return $this->store->transaction(function () use ($reader, $details): int|SavedListRefusal {
            $values = $this->values($reader, $details, null);
            if ($values instanceof SavedListRefusal) {
                return $values;
            }
            $id = $this->store->insert([...$values, 'owner_account_id' => $reader->account, 'definition' => $this->definitions->write($details->definition)]);
            // A list filed under no print channel is audited as before the channels (ADR-0098 item 7).
            $this->audit->record('lists.added', self::TYPE, $id, null, $values['print_channel_id'] === null ? array_diff_key($values, ['print_channel_id' => true]) : $values);

            return $id;
        });
    }

    public function change(ListReader $reader, int $id, ListDetails $details): ?SavedListRefusal
    {
        $this->keep();

        return $this->store->transaction(function () use ($reader, $id, $details): ?SavedListRefusal {
            $stored = $this->store->find($id);
            $problem = $this->changeProblem($reader, $stored);
            if ($problem !== null || $stored === null) {
                return new SavedListRefusal($problem ?? SavedListProblem::NotAvailable);
            }
            $values = $this->values($reader, $details, $stored);
            if ($values instanceof SavedListRefusal) {
                return $values;
            }
            $document = $this->definitions->write($details->definition);
            $before = ['name' => $stored->name, 'description' => $stored->description, 'list_group_id' => $stored->group, 'visibility' => $stored->visibility, 'print_channel_id' => $stored->printChannel];
            $changed = array_diff_assoc(array_map(strval(...), $values), array_map(strval(...), $before));
            if ($changed !== [] || $document !== $stored->document) {
                $this->store->update($id, [...$values, 'definition' => $document], true);
                $this->audit->record('lists.changed', self::TYPE, $id, array_intersect_key($before, $changed), [...array_intersect_key($values, $changed), 'definition_changed' => $document !== $stored->document]);
            }

            return null;
        });
    }

    public function duplicate(ListReader $reader, int $id, string $name): int|SavedListRefusal
    {
        $this->keep();

        return $this->store->transaction(function () use ($reader, $id, $name): int|SavedListRefusal {
            $stored = $this->store->find($id);
            $definition = $stored !== null && self::sees($reader, $stored) ? $this->definition($stored) : null;
            if ($stored === null || $definition === null) {
                return new SavedListRefusal(SavedListProblem::NotAvailable);
            }
            $values = [
                'name' => SavedListRules::free($name, 'List', $this->taken(null)),
                'description' => $stored->description,
                'list_group_id' => $stored->group,
                'visibility' => ListVisibility::Private->value,
                'print_channel_id' => $stored->printChannel,
            ];
            $copy = $this->store->insert([...$values, 'owner_account_id' => $reader->account, 'definition' => $this->definitions->write($definition)]);
            $this->audit->record('lists.duplicated', self::TYPE, $copy, null, ['source' => $id]);

            return $copy;
        });
    }

    public function delete(ListReader $reader, int $id): ?SavedListProblem
    {
        return $this->store->transaction(function () use ($reader, $id): ?SavedListProblem {
            $stored = $this->store->find($id);
            $problem = $this->changeProblem($reader, $stored);
            if ($problem === null && $stored !== null) {
                $this->store->delete($id);
                $this->audit->record('lists.deleted', self::TYPE, $id, ['name' => $stored->name, 'visibility' => $stored->visibility]);
            }

            return $problem;
        });
    }

    public function setArchived(ListReader $reader, int $id, bool $archived): ?SavedListProblem
    {
        return $this->store->transaction(function () use ($reader, $id, $archived): ?SavedListProblem {
            $stored = $this->store->find($id);
            $problem = $this->changeProblem($reader, $stored);
            if ($problem === null && $stored !== null && $stored->archived !== $archived) {
                $this->store->update($id, ['archived' => $archived], false);
                $this->audit->record($archived ? 'lists.archived' : 'lists.restored', self::TYPE, $id);
            }

            return $problem;
        });
    }

    public function setHidden(ListReader $reader, int $id, bool $hidden): ?SavedListProblem
    {
        return $this->store->transaction(function () use ($reader, $id, $hidden): ?SavedListProblem {
            $stored = $this->store->find($id);
            if ($stored === null || ! self::sees($reader, $stored)) {
                return SavedListProblem::NotAvailable;
            }
            if (! $reader->administers || $stored->builtInKey === null) {
                return SavedListProblem::NotAllowed;
            }
            if ($stored->hidden !== $hidden) {
                $this->store->update($id, ['hidden' => $hidden], false);
                $this->audit->record($hidden ? 'lists.hidden' : 'lists.shown', self::TYPE, $id);
            }

            return null;
        });
    }

    public function transfer(ListReader $reader, int $id, int $account): ?SavedListProblem
    {
        return $this->store->transaction(function () use ($reader, $id, $account): ?SavedListProblem {
            $stored = $this->store->find($id);
            $problem = $this->changeProblem($reader, $stored);
            if ($problem !== null || $stored === null) {
                return $problem;
            }
            if (! $reader->administers || $this->accounts->find($account) === null) {
                return SavedListProblem::NotAllowed;
            }
            if ($stored->owner !== $account) {
                $this->store->update($id, ['owner_account_id' => $account], false);
                $this->audit->record('lists.transferred', self::TYPE, $id, ['owner' => $stored->owner], ['owner' => $account]);
            }

            return null;
        });
    }

    public function freeName(string $wanted): string
    {
        return SavedListRules::free($wanted, 'List', $this->taken(null));
    }

    public function favourites(ListReader $reader): array
    {
        $marked = $this->store->favourites($reader->account);
        // Every page asks for the navigation: an account without a favourite costs one read.
        if ($marked === []) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (SavedList $list): int => $list->id, $this->visible($reader)),
            static fn (int $id): bool => in_array($id, $marked, true),
        ));
    }

    public function setFavourite(ListReader $reader, int $list, bool $favourite): bool
    {
        if ($this->find($reader, $list) === null) {
            return false;
        }
        $this->store->setFavourite($reader->account, $list, $favourite);

        return true;
    }

    public function mainList(ListReader $reader): ?int
    {
        $main = $this->store->preferences($reader->account)['main'];

        return $main !== null && $this->find($reader, $main) !== null ? $main : null;
    }

    public function setMainList(ListReader $reader, ?int $list): bool
    {
        if ($list !== null && $this->find($reader, $list) === null) {
            return false;
        }
        $this->store->setPreferences($reader->account, ['main' => $list]);

        return true;
    }

    public function columns(ListReader $reader, int $list): ?array
    {
        return $this->find($reader, $list) === null ? null : $this->store->columns($reader->account, $list);
    }

    public function setColumns(ListReader $reader, int $list, ?array $columns): bool
    {
        if ($this->find($reader, $list) === null) {
            return false;
        }
        if ($columns !== null && ! PresentationRules::chosen($columns)) {
            return false;
        }
        $this->store->setColumns($reader->account, $list, $columns);

        return true;
    }

    public function weeklyAgenda(ListReader $reader): WeeklyAgenda
    {
        $stored = $this->store->preferences($reader->account);
        if ($stored['weekly'] === WeeklyAgenda::ALL) {
            return new WeeklyAgenda(WeeklyAgenda::ALL);
        }
        if ($stored['weekly'] !== WeeklyAgenda::LIST) {
            return new WeeklyAgenda(WeeklyAgenda::MAIN);
        }
        $list = $stored['weeklyList'];

        // A list the reader can no longer read, or one deleted, falls back to all bookings (FR-USR-017 criterion 3, ADR-0097 item 6).
        return $list !== null && $this->find($reader, $list) !== null ? new WeeklyAgenda(WeeklyAgenda::LIST, $list) : new WeeklyAgenda(WeeklyAgenda::ALL);
    }

    public function setWeeklyAgenda(ListReader $reader, WeeklyAgenda $agenda): bool
    {
        $listed = $agenda->choice === WeeklyAgenda::LIST;
        if (! in_array($agenda->choice, [WeeklyAgenda::ALL, WeeklyAgenda::MAIN, WeeklyAgenda::LIST], true)
            || ($listed && ($agenda->list === null || $this->find($reader, $agenda->list) === null))) {
            return false;
        }
        $this->store->setPreferences($reader->account, ['weekly' => $agenda->choice, 'weeklyList' => $listed ? $agenda->list : null]);

        return true;
    }

    /**
     * Keeps what the system owns in step with the tenant (ADR-0079 items 5 and 6): the built-in
     * lists, one per parish among them, and nothing of an account that no longer exists.
     */
    private function keep(): void
    {
        $wanted = [];
        foreach (BuiltInList::cases() as $list) {
            if ($list !== BuiltInList::Parish) {
                $wanted[$list->value] = null;
            }
        }
        foreach ($this->parishes->all() as $parish) {
            $wanted[BuiltInList::Parish->value.':'.$parish->id] = $parish->id;
        }
        $this->store->keepBuiltIn($wanted);

        $known = $this->store->accounts();
        if ($known !== []) {
            $existing = [];
            foreach ($this->accounts->all() as $account) {
                $existing[] = $account->id;
            }
            $gone = array_values(array_diff($known, $existing));
            if ($gone !== []) {
                $this->store->forget($gone);
            }
        }
    }

    private static function sees(ListReader $reader, StoredList $list): bool
    {
        if ($list->builtInKey !== null) {
            return ! $list->hidden || $reader->administers;
        }

        return match ($list->visibility) {
            ListVisibility::Private->value => $list->owner === $reader->account,
            ListVisibility::AdministratorsOnly->value => $reader->administers,
            default => true,
        };
    }

    /** Why the reader may not change, archive or delete the list; null when they may. */
    private function changeProblem(ListReader $reader, ?StoredList $list): ?SavedListProblem
    {
        return match (true) {
            $list === null || ! self::sees($reader, $list) => SavedListProblem::NotAvailable,
            $list->builtInKey !== null => SavedListProblem::BuiltIn,
            $list->owner !== $reader->account && ! $reader->administers => SavedListProblem::NotAllowed,
            default => null,
        };
    }

    private function shown(ListReader $reader, StoredList $stored): SavedList
    {
        return new SavedList(
            $stored->id,
            $stored->builtInKey === null ? null : BuiltInList::from(explode(':', $stored->builtInKey)[0]),
            $stored->parish,
            $stored->name,
            $stored->description,
            $stored->group,
            ListVisibility::tryFrom($stored->visibility) ?? ListVisibility::Private,
            $stored->owner,
            $this->definition($stored),
            $stored->hidden,
            $stored->archived,
            $stored->changedAt,
            $this->changeProblem($reader, $stored) === null,
            $stored->printChannel,
        );
    }

    /** The definition of a list: the one a built-in list ships with, or the stored document. */
    private function definition(StoredList $stored): ?ListDefinition
    {
        if ($stored->builtInKey === null) {
            return $stored->document === null ? null : $this->definitions->read($stored->document);
        }
        $current = new ListCriterion('end', Operator::After, [self::SINCE]);

        return match (BuiltInList::from(explode(':', $stored->builtInKey)[0])) {
            BuiltInList::EverythingCurrent => new ListDefinition(BookingKind::cases(), [$current]),
            BuiltInList::CurrentEvents => new ListDefinition([BookingKind::Event], [$current]),
            BuiltInList::CurrentRentals => new ListDefinition([BookingKind::Rental], [$current]),
            BuiltInList::CurrentBlockedPeriods => new ListDefinition([BookingKind::BlockedPeriod], [$current]),
            BuiltInList::MyBookings => new ListDefinition([BookingKind::Event], [new ListCriterion('involved_persons', Operator::ContainsAnyOf, [ListCriterion::READER])]),
            BuiltInList::Parish => new ListDefinition(BookingKind::cases(), [
                new ListCriterion('parishes', Operator::ContainsAnyOf, [$stored->parish ?? 0]),
                new ListCriterion('end', Operator::After, [self::SINCE], Linkage::And),
            ]),
        };
    }

    /**
     * The columns a user's entries become, or why they are refused.
     *
     * @return array{name: string, description: ?string, list_group_id: ?int, visibility: string, print_channel_id: ?int}|SavedListRefusal
     */
    private function values(ListReader $reader, ListDetails $details, ?StoredList $stored): array|SavedListRefusal
    {
        $name = SavedListRules::name($details->name);
        $description = SavedListRules::description($details->description);
        $owns = $stored === null || $stored->owner === $reader->account;
        if ($name === null) {
            return new SavedListRefusal(SavedListProblem::InvalidName);
        }
        if ($description === false) {
            return new SavedListRefusal(SavedListProblem::InvalidDescription);
        }
        $problem = match (true) {
            SavedListRules::taken($name, $this->taken($stored?->id)) => SavedListProblem::NameTaken,
            $details->group !== null && $details->group !== $stored?->group && ! $this->offers($details->group) => SavedListProblem::UnknownGroup,
            // A list is filed under an active print channel; one it is filed under stays (ADR-0098 item 7).
            $details->printChannel !== null && $details->printChannel !== $stored?->printChannel && ! $this->channel($details->printChannel) => SavedListProblem::UnknownPrintChannel,
            // Only its owner makes a list private, and only an administrator keeps one for administrators.
            $details->visibility === ListVisibility::Private && ! $owns => SavedListProblem::NotAllowed,
            $details->visibility === ListVisibility::AdministratorsOnly && ! $reader->administers => SavedListProblem::NotAllowed,
            default => null,
        };
        if ($problem !== null) {
            return new SavedListRefusal($problem);
        }
        // A definition that stays as it is keeps working although an entry was deactivated since (FR-SRC-013).
        if ($stored === null || $this->definitions->write($details->definition) !== $stored->document) {
            $rows = $this->definitions->problemsOfSaving($details->definition);
            if ($rows !== []) {
                return new SavedListRefusal(SavedListProblem::Definition, $rows);
            }
        }

        return ['name' => $name, 'description' => $description, 'list_group_id' => $details->group, 'visibility' => $details->visibility->value, 'print_channel_id' => $details->printChannel];
    }

    /** @return list<string> the names no other list may take: those in use and those of the built-in lists */
    private function taken(?int $except): array
    {
        $parishes = [];
        foreach ($this->parishes->all() as $parish) {
            $parishes[] = $parish->name;
        }

        return [...$this->store->names($except), ...$this->names->all($parishes)];
    }

    private function channel(int $channel): bool
    {
        foreach ($this->catalogs->entries(CatalogKind::PrintChannel) as $entry) {
            if ($entry->id === $channel) {
                return $entry->active;
            }
        }

        return false;
    }

    private function offers(int $group): bool
    {
        foreach ($this->groups->groups() as $candidate) {
            if ($candidate->id === $group) {
                return $candidate->active;
            }
        }

        return false;
    }
}
