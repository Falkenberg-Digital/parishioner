<?php

declare(strict_types=1);

namespace App\Adapters\Http\Directory;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;

/**
 * The names of person groups as the reader sees them (ADR-0092 item 3): the entered name, or the
 * shipped name in the reader's language while nobody renamed the group; and the groups to choose
 * from, each with the parish and parents it lies under.
 */
final readonly class GroupNames
{
    public function __construct(private PersonGroups $groups, private Parishes $parishes) {}

    /** The name a reader sees for a group or a template entry. */
    public static function shown(?string $name, ?string $shipped): string
    {
        return $name ?? ($shipped === null ? '' : __('person_groups.shipped.'.$shipped));
    }

    /**
     * @param  list<PersonGroup>  $groups
     * @return array<int, string>
     */
    public function of(array $groups): array
    {
        $names = [];
        foreach ($groups as $group) {
            $names[$group->id] = self::shown($group->name, $group->shipped);
        }

        return $names;
    }

    /**
     * Every group to choose from, in the order of the grouped view, with its path.
     *
     * @return list<array{id: int, name: string, path: string, parish: int|null, active: bool}>
     */
    public function choices(): array
    {
        $groups = $this->groups->all();
        $names = $this->of($groups);
        $parents = [];
        foreach ($groups as $group) {
            $parents[$group->id] = $group->parent;
        }
        $parishes = $this->parishNames();

        return array_map(static function (PersonGroup $group) use ($names, $parents, $parishes): array {
            $path = [];
            for ($parent = $group->parent; $parent !== null; $parent = $parents[$parent] ?? null) {
                array_unshift($path, $names[$parent] ?? '');
            }
            array_unshift($path, $group->parish === null ? __('directory.whole_tenant') : ($parishes[$group->parish] ?? ''));

            return ['id' => $group->id, 'name' => $names[$group->id], 'path' => implode(' › ', $path), 'parish' => $group->parish, 'active' => $group->active];
        }, $groups);
    }

    /** @return list<array{id: int, name: string, active: bool}> */
    public function parishes(): array
    {
        return array_map(static fn (ParishSummary $parish): array => ['id' => $parish->id, 'name' => $parish->name, 'active' => $parish->active], $this->parishes->all());
    }

    /** @return array<int, string> */
    private function parishNames(): array
    {
        $names = [];
        foreach ($this->parishes->all() as $parish) {
            $names[$parish->id] = $parish->name;
        }

        return $names;
    }
}
