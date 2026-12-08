<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishListener;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\People\Contracts\GroupProblem;
use App\Modules\People\Contracts\ParishPersonGroup;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\TemplateEntry;
use App\Modules\People\Contracts\TenantPersonGroup;
use App\Modules\People\Domain\GroupTree;
use App\Modules\People\Domain\PersonRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The `person_groups`, `person_group_members` and `person_group_template` tables of the current
 * tenant (ADR-0092 item 3). The shipped groups of the whole tenant, the shipped template and the
 * groups of a parish are placed once, when first needed, and recorded in `person_group_shipments`,
 * so that a group an administrator removed does not come back. Every change is audited.
 */
final readonly class PersonGroupTable implements ParishListener, PersonGroups
{
    private const string GROUPS = 'person_groups';

    private const string MEMBERS = 'person_group_members';

    private const string TEMPLATE = 'person_group_template';

    private const string SHIPMENTS = 'person_group_shipments';

    /** Parishes is resolved when needed, because adding a parish calls this table (ADR-0092 item 3). */
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private Container $container) {}

    public function all(): array
    {
        $this->ship();
        $rows = $this->db()->table(self::GROUPS)->get(['id', 'parent_id', 'parish_id', 'shipped_key', 'name', 'display_order', 'active'])->all();
        $members = $this->db()->table(self::MEMBERS)->selectRaw('person_group_id, COUNT(*) AS members')->groupBy('person_group_id')->pluck('members', 'person_group_id')->all();
        $byParish = [];
        $groups = [];
        $children = [];
        foreach ($rows as $row) {
            $row = self::fields($row);
            $id = self::int($row['id']);
            $parent = self::nullableInt($row['parent_id']);
            $groups[$id] = $row;
            $byParish[self::nullableInt($row['parish_id']) ?? 0][$id] = ['parent' => $parent, 'order' => self::int($row['display_order'])];
            if ($parent !== null) {
                $children[$parent] = ($children[$parent] ?? 0) + 1;
            }
        }
        $order = [0];
        foreach ($this->parishIds() as $parish) {
            $order[] = $parish;
        }
        $order = [...$order, ...array_diff(array_keys($byParish), $order)];

        $all = [];
        foreach ($order as $parish) {
            foreach (GroupTree::ordered($byParish[$parish] ?? []) as $entry) {
                $row = $groups[$entry['id']];
                $all[] = new PersonGroup(
                    $entry['id'],
                    self::nullableText($row['name']),
                    self::nullableText($row['shipped_key']),
                    self::nullableInt($row['parent_id']),
                    self::nullableInt($row['parish_id']),
                    (bool) $row['active'],
                    self::int($members[$entry['id']] ?? 0),
                    $children[$entry['id']] ?? 0,
                );
            }
        }

        return $all;
    }

    public function members(int $group): array
    {
        return array_values(array_map(self::int(...), $this->db()->table(self::MEMBERS)->where('person_group_id', $group)->pluck('person_id')->all()));
    }

    public function groupsOf(int $person): array
    {
        return array_values(array_map(self::int(...), $this->db()->table(self::MEMBERS)->where('person_id', $person)->orderBy('person_group_id')->pluck('person_group_id')->all()));
    }

    public function add(string $name, ?int $parent, ?int $parish, int $actor): int|GroupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return GroupProblem::InvalidName;
        }
        $this->ship();

        return $this->db()->transaction(function () use ($name, $parent, $parish, $actor): int|GroupProblem {
            if ($parent !== null) {
                $row = $this->db()->table(self::GROUPS)->where('id', $parent)->first(['parish_id']);
                if ($row === null) {
                    return GroupProblem::UnknownParent;
                }
                // A child lies in the parish of its parent (FR-DIR-012).
                $parish = self::nullableInt($row->parish_id);
            } elseif ($parish !== null && ! in_array($parish, $this->parishIds(), true)) {
                return GroupProblem::UnknownParish;
            }
            $now = $this->clock->now();
            $id = self::int($this->db()->table(self::GROUPS)->insertGetId([
                'parent_id' => $parent,
                'parish_id' => $parish,
                'name' => $name,
                'display_order' => $this->nextOrder($parent, $parish),
                'active' => true,
                'created_by' => $actor,
                'updated_by' => $actor,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->audit->record('person_groups.added', 'person_group', $id, null, ['name' => $name, 'parent' => $parent, 'parish' => $parish]);

            return $id;
        });
    }

    public function change(int $group, string $name, ?int $parent, int $actor): ?GroupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return GroupProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($group, $name, $parent, $actor): ?GroupProblem {
            $row = $this->row($group);
            $before = ['name' => self::nullableText($row['name']), 'parent' => self::nullableInt($row['parent_id'])];
            if ($parent !== null) {
                $parentRow = $this->db()->table(self::GROUPS)->where('id', $parent)->first(['parish_id']);
                if ($parentRow === null) {
                    return GroupProblem::UnknownParent;
                }
                if (self::nullableInt($parentRow->parish_id) !== self::nullableInt($row['parish_id'])) {
                    return GroupProblem::OtherParish;
                }
                $parents = [];
                foreach ($this->db()->table(self::GROUPS)->get(['id', 'parent_id'])->all() as $entry) {
                    $parents[self::int($entry->id)] = self::nullableInt($entry->parent_id);
                }
                if (GroupTree::wouldCycle($parents, $group, $parent)) {
                    return GroupProblem::OwnAncestor;
                }
            }
            $after = ['name' => $name, 'parent' => $parent];
            $shippedName = $row['shipped_key'] !== null && $row['name'] === null;
            if ($before === $after && ! $shippedName) {
                return null;
            }
            $update = ['name' => $name, 'parent_id' => $parent, 'updated_by' => $actor, 'updated_at' => $this->clock->now()];
            if ($before['parent'] !== $parent) {
                $update['display_order'] = $this->nextOrder($parent, self::nullableInt($row['parish_id']));
            }
            $this->db()->table(self::GROUPS)->where('id', $group)->update($update);
            $this->audit->record('person_groups.changed', 'person_group', $group, $before, $after);

            return null;
        });
    }

    public function setActive(int $group, bool $active, int $actor): void
    {
        $this->db()->transaction(function () use ($group, $active, $actor): void {
            if ((bool) $this->row($group)['active'] !== $active) {
                $this->db()->table(self::GROUPS)->where('id', $group)->update(['active' => $active, 'updated_by' => $actor, 'updated_at' => $this->clock->now()]);
                $this->audit->record($active ? 'person_groups.reactivated' : 'person_groups.deactivated', 'person_group', $group);
            }
        });
    }

    public function move(int $group, int $step, int $actor): void
    {
        if ($step !== -1 && $step !== 1) {
            throw new InvalidArgumentException('A group moves one place at a time.');
        }
        $this->db()->transaction(function () use ($group, $step, $actor): void {
            $row = $this->row($group);
            $siblings = $this->db()->table(self::GROUPS)
                ->where('parent_id', $row['parent_id'])
                ->where('parish_id', $row['parish_id'])
                ->orderBy('display_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $siblings = array_map(self::int(...), $siblings);
            $from = (int) array_search($group, $siblings, true);
            $to = $from + $step;
            if ($to < 0 || $to >= count($siblings)) {
                return;
            }
            [$siblings[$from], $siblings[$to]] = [$siblings[$to], $siblings[$from]];
            foreach ($siblings as $position => $id) {
                $this->db()->table(self::GROUPS)->where('id', $id)->update(['display_order' => $position + 1]);
            }
            $this->db()->table(self::GROUPS)->where('id', $group)->update(['updated_by' => $actor, 'updated_at' => $this->clock->now()]);
            $this->audit->record('person_groups.moved', 'person_group', $group, ['position' => $from + 1], ['position' => $to + 1]);
        });
    }

    public function remove(int $group, int $actor): ?GroupProblem
    {
        return $this->db()->transaction(function () use ($group): ?GroupProblem {
            $row = $this->row($group);
            if ($this->db()->table(self::GROUPS)->where('parent_id', $group)->exists()) {
                return GroupProblem::HasChildren;
            }
            // The members stay in the directory; only their membership of this group ends (FR-DIR-011).
            $this->db()->table(self::MEMBERS)->where('person_group_id', $group)->delete();
            $this->db()->table(self::GROUPS)->where('id', $group)->delete();
            $this->audit->record('person_groups.removed', 'person_group', $group, ['name' => self::nullableText($row['name']), 'shipped' => self::nullableText($row['shipped_key'])]);

            return null;
        });
    }

    public function assign(int $person, array $groups, int $actor): ?GroupProblem
    {
        $groups = array_values(array_unique($groups));
        sort($groups);

        return $this->db()->transaction(function () use ($person, $groups): ?GroupProblem {
            if (count($groups) !== $this->db()->table(self::GROUPS)->whereIn('id', $groups)->count()) {
                return GroupProblem::UnknownGroup;
            }
            $before = $this->groupsOf($person);
            if ($before === $groups) {
                return null;
            }
            $this->db()->table(self::MEMBERS)->where('person_id', $person)->delete();
            $this->db()->table(self::MEMBERS)->insert(array_map(static fn (int $group): array => ['person_group_id' => $group, 'person_id' => $person], $groups));
            $this->audit->record('people.groups-changed', 'person', $person, ['groups' => $before], ['groups' => $groups]);

            return null;
        });
    }

    public function template(): array
    {
        $this->ship();

        return array_values(array_map(
            static fn (object $row): TemplateEntry => new TemplateEntry(self::int($row->id), self::nullableText($row->name), self::nullableText($row->shipped_key)),
            $this->db()->table(self::TEMPLATE)->orderBy('display_order')->orderBy('id')->get(['id', 'name', 'shipped_key'])->all(),
        ));
    }

    public function addToTemplate(string $name, int $actor): int|GroupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return GroupProblem::InvalidName;
        }
        $this->ship();

        return $this->db()->transaction(function () use ($name): int {
            $order = $this->db()->table(self::TEMPLATE)->max('display_order');
            $id = self::int($this->db()->table(self::TEMPLATE)->insertGetId(['name' => $name, 'display_order' => (is_numeric($order) ? (int) $order : 0) + 1]));
            $this->audit->record('person_group_template.added', 'person_group_template', $id, null, ['name' => $name]);

            return $id;
        });
    }

    public function renameInTemplate(int $entry, string $name, int $actor): ?GroupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return GroupProblem::InvalidName;
        }
        $this->db()->transaction(function () use ($entry, $name): void {
            $row = $this->templateRow($entry);
            if ($row['name'] !== $name) {
                $this->db()->table(self::TEMPLATE)->where('id', $entry)->update(['name' => $name]);
                $this->audit->record('person_group_template.renamed', 'person_group_template', $entry, ['name' => $row['name'], 'shipped' => $row['shipped_key']], ['name' => $name]);
            }
        });

        return null;
    }

    public function removeFromTemplate(int $entry, int $actor): void
    {
        $this->db()->transaction(function () use ($entry): void {
            $row = $this->templateRow($entry);
            $this->db()->table(self::TEMPLATE)->where('id', $entry)->delete();
            $this->audit->record('person_group_template.removed', 'person_group_template', $entry, ['name' => $row['name'], 'shipped' => $row['shipped_key']]);
        });
    }

    public function moveInTemplate(int $entry, int $step, int $actor): void
    {
        if ($step !== -1 && $step !== 1) {
            throw new InvalidArgumentException('An entry moves one place at a time.');
        }
        $this->db()->transaction(function () use ($entry, $step): void {
            $this->templateRow($entry);
            $ids = array_map(self::int(...), $this->db()->table(self::TEMPLATE)->orderBy('display_order')->orderBy('id')->lockForUpdate()->pluck('id')->all());
            $from = (int) array_search($entry, $ids, true);
            $to = $from + $step;
            if ($to < 0 || $to >= count($ids)) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $position => $id) {
                $this->db()->table(self::TEMPLATE)->where('id', $id)->update(['display_order' => $position + 1]);
            }
            $this->audit->record('person_group_template.moved', 'person_group_template', $entry, ['position' => $from + 1], ['position' => $to + 1]);
        });
    }

    /**
     * A new parish receives the groups of the template as it stands (FR-DIR-011, FR-ADM-024): a later
     * change of the template changes no group that exists.
     */
    public function parishAdded(int $parish): void
    {
        $this->ship();
        $this->shipParish($parish);
    }

    /** Places what was never shipped: the groups of the whole tenant, the template and each parish's groups. */
    private function ship(): void
    {
        $shipped = array_flip(array_map(self::text(...), $this->db()->table(self::SHIPMENTS)->pluck('subject')->all()));
        if (! isset($shipped['tenant'])) {
            $this->db()->transaction(function (): void {
                if ($this->claim('tenant')) {
                    $now = $this->clock->now();
                    foreach (TenantPersonGroup::cases() as $position => $group) {
                        $this->db()->table(self::GROUPS)->insert(['parish_id' => null, 'shipped_key' => $group->value, 'display_order' => $position + 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            });
        }
        if (! isset($shipped['template'])) {
            $this->db()->transaction(function (): void {
                if ($this->claim('template')) {
                    foreach (ParishPersonGroup::cases() as $position => $group) {
                        $this->db()->table(self::TEMPLATE)->insert(['shipped_key' => $group->value, 'display_order' => $position + 1]);
                    }
                }
            });
        }
        foreach ($this->parishIds() as $parish) {
            if (! isset($shipped['parish:'.$parish])) {
                $this->shipParish($parish);
            }
        }
    }

    private function shipParish(int $parish): void
    {
        $this->db()->transaction(function () use ($parish): void {
            if (! $this->claim('parish:'.$parish)) {
                return;
            }
            $now = $this->clock->now();
            foreach ($this->db()->table(self::TEMPLATE)->orderBy('display_order')->orderBy('id')->get(['shipped_key', 'name'])->all() as $position => $entry) {
                $this->db()->table(self::GROUPS)->insert([
                    'parish_id' => $parish,
                    'shipped_key' => $entry->shipped_key,
                    'name' => $entry->name,
                    'display_order' => $position + 1,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /** Records a shipment; false when another request recorded it first. */
    private function claim(string $subject): bool
    {
        return $this->db()->table(self::SHIPMENTS)->insertOrIgnore(['subject' => $subject]) === 1;
    }

    /** @return list<int> the parishes in their order */
    private function parishIds(): array
    {
        return array_map(static fn (ParishSummary $parish): int => $parish->id, $this->container->make(Parishes::class)->all());
    }

    private function nextOrder(?int $parent, ?int $parish): int
    {
        $highest = $this->db()->table(self::GROUPS)->where('parent_id', $parent)->where('parish_id', $parish)->max('display_order');

        return (is_numeric($highest) ? (int) $highest : 0) + 1;
    }

    /** @return array<string, mixed> */
    private function row(int $group): array
    {
        $row = $this->db()->table(self::GROUPS)->where('id', $group)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('There is no such person group.');
        }

        return self::fields($row);
    }

    /** @return array<string, mixed> */
    private function templateRow(int $entry): array
    {
        $row = $this->db()->table(self::TEMPLATE)->where('id', $entry)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('There is no such template entry.');
        }

        return self::fields($row);
    }

    private static function name(string $name): ?string
    {
        $name = PersonRules::text($name);

        return $name === null || mb_strlen($name) > self::NAME_LENGTH ? null : $name;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function nullableText(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * The columns of a row by name.
     *
     * @return array<string, mixed>
     */
    private static function fields(object $row): array
    {
        $fields = [];
        foreach (get_object_vars($row) as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }
}
