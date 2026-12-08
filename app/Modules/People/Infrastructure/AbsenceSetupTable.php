<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\People\Contracts\SetupProblem;
use App\Modules\People\Domain\AbsenceDefaults;
use App\Modules\People\Domain\PersonRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Database\DisplayOrder;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The `staff_groups`, `staff_group_members`, `staff_group_keepers` and `absence_types` tables of the
 * current tenant (ADR-0093 items 1 to 3 and 5). The shipped groups and types are placed once, when
 * first read, and recorded in `absence_shipments`, so that an entry an administrator removed does
 * not come back. Every change runs in a transaction and is audited in it.
 */
final readonly class AbsenceSetupTable implements AbsenceSetup
{
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function entries(SetupKind $kind): array
    {
        $this->ship($kind);
        $absences = $this->db()->table('absences')
            ->selectRaw($kind === SetupKind::StaffGroup ? 'staff_group_id AS entry, COUNT(*) AS used' : 'absence_type_id AS entry, COUNT(*) AS used')
            ->groupBy(self::column($kind))->pluck('used', 'entry')->all();
        $members = [];
        $keepers = [];
        if ($kind === SetupKind::StaffGroup) {
            $members = $this->db()->table('staff_group_members')->selectRaw('staff_group_id, COUNT(*) AS members')->groupBy('staff_group_id')->pluck('members', 'staff_group_id')->all();
            foreach ($this->db()->table('staff_group_keepers')->orderBy('account_id')->get(['staff_group_id', 'account_id'])->all() as $row) {
                $keepers[self::int($row->staff_group_id)][] = self::int($row->account_id);
            }
        }

        return array_map(static function (array $row) use ($kind, $absences, $members, $keepers): SetupEntry {
            $id = self::int($row['id'] ?? null);

            return new SetupEntry(
                $id,
                $kind,
                self::nullableText($row['name'] ?? null),
                self::nullableText($row['shipped_key'] ?? null),
                (bool) ($row['active'] ?? false),
                self::int($members[$id] ?? 0),
                self::int($absences[$id] ?? 0),
                $keepers[$id] ?? [],
            );
        }, self::order($kind)->rows($this->db()));
    }

    public function add(SetupKind $kind, string $name, int $actor): int|SetupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return SetupProblem::InvalidName;
        }
        $this->ship($kind);

        return $this->db()->transaction(function () use ($kind, $name, $actor): int|SetupProblem {
            if ($this->taken($kind, $name, null)) {
                return SetupProblem::NameTaken;
            }
            $now = $this->clock->now();
            $id = self::int($this->db()->table(self::table($kind))->insertGetId([
                'name' => $name,
                'display_order' => self::order($kind)->next($this->db()),
                'active' => true,
                'created_by' => $actor,
                'updated_by' => $actor,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->audit->record(self::action($kind, 'added'), $kind->value, $id, null, ['name' => $name]);

            return $id;
        });
    }

    public function rename(SetupKind $kind, int $id, string $name, int $actor): ?SetupProblem
    {
        $name = self::name($name);
        if ($name === null) {
            return SetupProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($kind, $id, $name, $actor): ?SetupProblem {
            $row = $this->row($kind, $id);
            if ($this->taken($kind, $name, $id)) {
                return SetupProblem::NameTaken;
            }
            if ($row['name'] !== $name) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['name' => $name, 'updated_by' => $actor, 'updated_at' => $this->clock->now()]);
                $this->audit->record(self::action($kind, 'renamed'), $kind->value, $id, ['name' => $row['name'], 'shipped' => $row['shipped_key']], ['name' => $name]);
            }

            return null;
        });
    }

    public function setActive(SetupKind $kind, int $id, bool $active, int $actor): void
    {
        $this->db()->transaction(function () use ($kind, $id, $active, $actor): void {
            if ((bool) $this->row($kind, $id)['active'] !== $active) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['active' => $active, 'updated_by' => $actor, 'updated_at' => $this->clock->now()]);
                $this->audit->record(self::action($kind, $active ? 'reactivated' : 'deactivated'), $kind->value, $id);
            }
        });
    }

    public function move(SetupKind $kind, int $id, int $step, int $actor): void
    {
        $this->db()->transaction(function () use ($kind, $id, $step, $actor): void {
            $this->row($kind, $id);
            $moved = self::order($kind)->move($this->db(), $id, $step);
            if ($moved !== null) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['updated_by' => $actor, 'updated_at' => $this->clock->now()]);
                $this->audit->record(self::action($kind, 'moved'), $kind->value, $id, ['position' => $moved[0]], ['position' => $moved[1]]);
            }
        });
    }

    public function remove(SetupKind $kind, int $id, int $actor): ?SetupProblem
    {
        return $this->db()->transaction(function () use ($kind, $id): ?SetupProblem {
            $row = $this->row($kind, $id);
            if ($this->db()->table('absences')->where(self::column($kind), $id)->exists()) {
                return SetupProblem::InUse;
            }
            // Members and keepers end with the group; the persons and accounts stay.
            $this->db()->table(self::table($kind))->where('id', $id)->delete();
            $this->audit->record(self::action($kind, 'removed'), $kind->value, $id, ['name' => $row['name'], 'shipped' => $row['shipped_key']]);

            return null;
        });
    }

    public function members(int $group): array
    {
        return array_values(array_map(self::int(...), $this->db()->table('staff_group_members')->where('staff_group_id', $group)->orderBy('person_id')->pluck('person_id')->all()));
    }

    public function setMembers(int $group, array $persons, int $actor): void
    {
        $this->replace($group, 'staff_group_members', 'person_id', 'people', $persons, 'staff_groups.members-changed', $actor);
    }

    public function setKeepers(int $group, array $accounts, int $actor): void
    {
        $this->replace($group, 'staff_group_keepers', 'account_id', 'accounts', $accounts, 'staff_groups.keepers-changed', $actor);
    }

    /**
     * Replaces the persons or accounts of a group; one that does not exist throws.
     *
     * @param  list<int>  $ids
     */
    private function replace(int $group, string $table, string $column, string $of, array $ids, string $action, int $actor): void
    {
        $ids = array_values(array_unique($ids));
        sort($ids);
        $this->db()->transaction(function () use ($group, $table, $column, $of, $ids, $action, $actor): void {
            $this->row(SetupKind::StaffGroup, $group);
            if (count($ids) !== $this->db()->table($of)->whereIn('id', $ids)->count()) {
                throw new InvalidArgumentException("An entry of {$of} does not exist.");
            }
            $before = array_values(array_map(self::int(...), $this->db()->table($table)->where('staff_group_id', $group)->orderBy($column)->pluck($column)->all()));
            if ($before === $ids) {
                return;
            }
            $this->db()->table($table)->where('staff_group_id', $group)->delete();
            $this->db()->table($table)->insert(array_map(static fn (int $id): array => ['staff_group_id' => $group, $column => $id], $ids));
            $this->db()->table('staff_groups')->where('id', $group)->update(['updated_by' => $actor, 'updated_at' => $this->clock->now()]);
            $this->audit->record($action, 'staff_group', $group, [$column => $before], [$column => $ids]);
        });
    }

    /** Places the shipped entries of a kind, once (ADR-0093 item 1). Shipping is not audited. */
    private function ship(SetupKind $kind): void
    {
        $subject = self::table($kind);
        if ($this->db()->table('absence_shipments')->where('subject', $subject)->exists()) {
            return;
        }
        $this->db()->transaction(function () use ($kind, $subject): void {
            if ($this->db()->table('absence_shipments')->insertOrIgnore(['subject' => $subject]) !== 1) {
                return;
            }
            $now = $this->clock->now();
            $keys = $kind === SetupKind::StaffGroup ? AbsenceDefaults::STAFF_GROUPS : AbsenceDefaults::ABSENCE_TYPES;
            foreach ($keys as $position => $key) {
                $this->db()->table($subject)->insertOrIgnore(['shipped_key' => $key, 'display_order' => $position + 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        });
    }

    private function taken(SetupKind $kind, string $name, ?int $except): bool
    {
        return $this->db()->table(self::table($kind))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($except !== null, static fn ($query) => $query->where('id', '!=', $except))
            ->lockForUpdate()
            ->exists();
    }

    /** @return array<string, mixed> */
    private function row(SetupKind $kind, int $id): array
    {
        $row = $this->db()->table(self::table($kind))->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No {$kind->value} {$id}.");
        }
        $fields = [];
        foreach (get_object_vars($row) as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    private static function name(string $name): ?string
    {
        $name = PersonRules::text($name);

        return $name === null || mb_strlen($name) > self::NAME_LENGTH ? null : $name;
    }

    private static function order(SetupKind $kind): DisplayOrder
    {
        return new DisplayOrder(self::table($kind));
    }

    private static function table(SetupKind $kind): string
    {
        return $kind === SetupKind::StaffGroup ? 'staff_groups' : 'absence_types';
    }

    private static function column(SetupKind $kind): string
    {
        return $kind === SetupKind::StaffGroup ? 'staff_group_id' : 'absence_type_id';
    }

    private static function action(SetupKind $kind, string $verb): string
    {
        return self::table($kind).'.'.$verb;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function nullableText(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
