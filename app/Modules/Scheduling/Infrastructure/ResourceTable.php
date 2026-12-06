<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\BuildingSummary;
use App\Modules\Scheduling\Contracts\CouplingSummary;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\ResourceProblem;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\RoomGroupKind;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Modules\Scheduling\Domain\ResourceRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The resource catalog's tables of the current tenant (ADR-0047). Every change runs in a
 * transaction and is audited in it (ADR-0035).
 */
final readonly class ResourceTable implements ResourceCatalog
{
    private const array TABLES = [
        'building' => 'buildings',
        'group' => 'room_groups',
        'room' => 'rooms',
        'equipment' => 'equipment',
    ];

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private Parishes $parishes) {}

    public function buildings(): array
    {
        return array_map(static fn (array $row): BuildingSummary => new BuildingSummary(
            self::int($row['id']),
            self::int($row['parish_id']),
            self::text($row['name']),
            self::text($row['site']),
            self::optional($row['colour']),
            (bool) $row['active'],
        ), $this->ordered(ResourceKind::Building));
    }

    public function groups(): array
    {
        $this->equipmentGroup();

        return array_map(static fn (array $row): RoomGroupSummary => new RoomGroupSummary(
            self::int($row['id']),
            self::optional($row['name']),
            RoomGroupKind::from(self::text($row['kind'])),
            (bool) $row['active'],
        ), $this->ordered(ResourceKind::Group));
    }

    public function rooms(): array
    {
        return array_map(static fn (array $row): RoomSummary => new RoomSummary(
            self::int($row['id']),
            self::int($row['building_id']),
            self::int($row['room_group_id']),
            self::text($row['short_code']),
            self::text($row['name']),
            self::int($row['buffer_days_before']),
            self::int($row['buffer_days_after']),
            self::optional($row['colour']),
            (bool) $row['approval_required'],
            (bool) $row['active'],
        ), $this->ordered(ResourceKind::Room));
    }

    public function equipment(): array
    {
        return array_map(static fn (array $row): EquipmentSummary => new EquipmentSummary(
            self::int($row['id']),
            $row['room_id'] === null ? null : self::int($row['room_id']),
            self::text($row['name']),
            self::optional($row['colour']),
            (bool) $row['approval_required'],
            (bool) $row['active'],
        ), $this->ordered(ResourceKind::Equipment));
    }

    public function couplings(): array
    {
        $rows = $this->db()->table('room_couplings')->orderBy('blocking_room_id')->orderBy('blocked_room_id')->get(['id', 'blocking_room_id', 'blocked_room_id', 'reason'])->all();

        return array_values(array_map(static fn (object $row): CouplingSummary => new CouplingSummary(
            self::int($row->id ?? null),
            self::int($row->blocking_room_id ?? null),
            self::int($row->blocked_room_id ?? null),
            self::optional($row->reason ?? null),
        ), $rows));
    }

    public function addBuilding(BuildingDetails $details): int|ResourceProblem
    {
        $values = $this->buildingValues($details->name, $details->site, $details->colour);
        if ($values instanceof ResourceProblem) {
            return $values;
        }
        $parish = $this->parish($details->parishId);
        if ($parish === null) {
            return ResourceProblem::UnknownParish;
        }
        if (! $parish->active) {
            return ResourceProblem::InactiveParish;
        }

        return $this->db()->transaction(fn (): int => $this->insert(ResourceKind::Building, ['parish_id' => $parish->id] + $values));
    }

    public function changeBuilding(int $building, string $name, string $site, ?string $colour): ?ResourceProblem
    {
        $values = $this->buildingValues($name, $site, $colour);

        return $values instanceof ResourceProblem ? $values : $this->db()->transaction(function () use ($building, $values): null {
            $this->update(ResourceKind::Building, $building, $values);

            return null;
        });
    }

    public function addGroup(string $name): int|ResourceProblem
    {
        $name = ResourceRules::name($name);
        if ($name === null) {
            return ResourceProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($name): int {
            $this->equipmentGroup();

            return $this->insert(ResourceKind::Group, ['kind' => RoomGroupKind::Standard->value, 'name' => $name]);
        });
    }

    public function renameGroup(int $group, string $name): ?ResourceProblem
    {
        $name = ResourceRules::name($name);
        if ($name === null) {
            return ResourceProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($group, $name): ?ResourceProblem {
            if ($this->row(ResourceKind::Group, $group)['kind'] === RoomGroupKind::Equipment->value) {
                return ResourceProblem::EquipmentGroupFixed;
            }
            $this->update(ResourceKind::Group, $group, ['name' => $name]);

            return null;
        });
    }

    public function addRoom(RoomDetails $details): int|ResourceProblem
    {
        return $this->db()->transaction(function () use ($details): int|ResourceProblem {
            $values = $this->roomValues($details, null);

            return $values instanceof ResourceProblem ? $values : $this->insert(ResourceKind::Room, $values);
        });
    }

    public function changeRoom(int $room, RoomDetails $details): ?ResourceProblem
    {
        return $this->db()->transaction(function () use ($room, $details): ?ResourceProblem {
            $values = $this->roomValues($details, $this->row(ResourceKind::Room, $room));
            if ($values instanceof ResourceProblem) {
                return $values;
            }
            $this->update(ResourceKind::Room, $room, $values);

            return null;
        });
    }

    public function addEquipment(EquipmentDetails $details): int|ResourceProblem
    {
        return $this->db()->transaction(function () use ($details): int|ResourceProblem {
            $this->equipmentGroup();
            $values = $this->equipmentValues($details, null);

            return $values instanceof ResourceProblem ? $values : $this->insert(ResourceKind::Equipment, $values);
        });
    }

    public function changeEquipment(int $equipment, EquipmentDetails $details): ?ResourceProblem
    {
        return $this->db()->transaction(function () use ($equipment, $details): ?ResourceProblem {
            $values = $this->equipmentValues($details, $this->row(ResourceKind::Equipment, $equipment));
            if ($values instanceof ResourceProblem) {
                return $values;
            }
            $this->update(ResourceKind::Equipment, $equipment, $values);

            return null;
        });
    }

    public function setActive(ResourceKind $kind, int $id, bool $active): ?ResourceProblem
    {
        return $this->db()->transaction(function () use ($kind, $id, $active): ?ResourceProblem {
            $row = $this->row($kind, $id);
            if ($kind === ResourceKind::Group && $row['kind'] === RoomGroupKind::Equipment->value) {
                return ResourceProblem::EquipmentGroupFixed;
            }
            if ((bool) $row['active'] !== $active) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
                $this->audit->record('resources.'.$kind->value.($active ? '-reactivated' : '-deactivated'), $kind->value, $id);
            }

            return null;
        });
    }

    public function move(ResourceKind $kind, int $id, int $step): void
    {
        if ($step !== -1 && $step !== 1) {
            throw new InvalidArgumentException('An entry moves one place at a time.');
        }
        $this->db()->transaction(function () use ($kind, $id, $step): void {
            $this->row($kind, $id);
            $ids = $this->numbered($kind);
            $from = (int) array_search($id, $ids, true);
            $to = $from + $step;
            if ($to < 0 || $to >= count($ids)) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->store($kind, array_values($ids));
            $this->audit->record('resources.'.$kind->value.'-moved', $kind->value, $id, ['position' => $from + 1], ['position' => $to + 1]);
        });
    }

    public function couple(int $blockingRoom, int $blockedRoom, ?string $reason): int|ResourceProblem
    {
        $reason = ResourceRules::reason($reason);
        if ($reason === false) {
            return ResourceProblem::InvalidReason;
        }
        if ($blockingRoom === $blockedRoom) {
            return ResourceProblem::SameRoom;
        }

        return $this->db()->transaction(function () use ($blockingRoom, $blockedRoom, $reason): int|ResourceProblem {
            $rooms = $this->db()->table('rooms')->whereIn('id', [$blockingRoom, $blockedRoom])->where('active', true)->lockForUpdate()->count();
            if ($rooms !== 2) {
                return ResourceProblem::UnknownRoom;
            }
            $pair = ['blocking_room_id' => $blockingRoom, 'blocked_room_id' => $blockedRoom];
            if ($this->db()->table('room_couplings')->where($pair)->exists()) {
                return ResourceProblem::CouplingExists;
            }
            $now = $this->clock->now();
            $id = self::int($this->db()->table('room_couplings')->insertGetId($pair + ['reason' => $reason, 'created_at' => $now, 'updated_at' => $now]));
            $this->audit->record('resources.coupling-added', 'coupling', $id, null, ['blocking_room' => $blockingRoom, 'blocked_room' => $blockedRoom, 'reason' => $reason]);

            return $id;
        });
    }

    public function changeCoupling(int $coupling, ?string $reason): ?ResourceProblem
    {
        $reason = ResourceRules::reason($reason);
        if ($reason === false) {
            return ResourceProblem::InvalidReason;
        }

        return $this->db()->transaction(function () use ($coupling, $reason): null {
            $before = $this->coupling($coupling)['reason'];
            if ($before !== $reason) {
                $this->db()->table('room_couplings')->where('id', $coupling)->update(['reason' => $reason, 'updated_at' => $this->clock->now()]);
                $this->audit->record('resources.coupling-changed', 'coupling', $coupling, ['reason' => $before], ['reason' => $reason]);
            }

            return null;
        });
    }

    public function uncouple(int $coupling): void
    {
        $this->db()->transaction(function () use ($coupling): void {
            $row = $this->coupling($coupling);
            $this->db()->table('room_couplings')->where('id', $coupling)->delete();
            $this->audit->record('resources.coupling-removed', 'coupling', $coupling, [
                'blocking_room' => self::int($row['blocking_room_id']),
                'blocked_room' => self::int($row['blocked_room_id']),
                'reason' => $row['reason'],
            ]);
        });
    }

    /** @return array<string, mixed>|ResourceProblem */
    private function buildingValues(string $name, string $site, ?string $colour): array|ResourceProblem
    {
        $name = ResourceRules::name($name);
        $site = ResourceRules::name($site);
        $colour = ResourceRules::colour($colour);

        return match (true) {
            $name === null => ResourceProblem::InvalidName,
            $site === null => ResourceProblem::InvalidSite,
            $colour === false => ResourceProblem::InvalidColour,
            default => ['name' => $name, 'site' => $site, 'colour' => $colour],
        };
    }

    /**
     * The room's columns, or why they are refused. A building or group the room is not in already
     * must be active, and the building must be of the same parish (ADR-0047 items 3 to 5).
     *
     * @param  array<mixed>|null  $current
     * @return array<string, mixed>|ResourceProblem
     */
    private function roomValues(RoomDetails $details, ?array $current): array|ResourceProblem
    {
        $name = ResourceRules::name($details->name);
        $colour = ResourceRules::colour($details->colour);
        $building = $this->db()->table('buildings')->where('id', $details->buildingId)->first(['parish_id', 'active']);
        $group = $this->db()->table('room_groups')->where('id', $details->groupId)->first(['kind', 'active']);
        $parish = $building === null ? null : $this->parish(self::int($building->parish_id ?? null));
        $keepsBuilding = $current !== null && self::int($current['building_id']) === $details->buildingId;
        $keepsGroup = $current !== null && self::int($current['room_group_id']) === $details->groupId;
        $code = ResourceRules::shortCode($details->shortCode, $parish === null ? '' : $parish->shortCode);

        return match (true) {
            $name === null => ResourceProblem::InvalidName,
            $parish === null || ! ($keepsBuilding || (bool) ($building->active ?? false)) => ResourceProblem::UnknownBuilding,
            $current !== null && ! $keepsBuilding && $this->parishOfBuilding(self::int($current['building_id'])) !== $parish->id => ResourceProblem::OtherParish,
            $group === null || ($group->kind ?? null) !== RoomGroupKind::Standard->value || ! ($keepsGroup || (bool) ($group->active ?? false)) => ResourceProblem::UnknownGroup,
            $code === null => ResourceProblem::InvalidShortCode,
            $this->codeTaken($code, $current === null ? null : self::int($current['id'])) => ResourceProblem::ShortCodeTaken,
            ! ResourceRules::buffer($details->bufferDaysBefore) || ! ResourceRules::buffer($details->bufferDaysAfter) => ResourceProblem::InvalidBuffer,
            $colour === false => ResourceProblem::InvalidColour,
            default => [
                'building_id' => $details->buildingId,
                'room_group_id' => $details->groupId,
                'short_code' => $code,
                'name' => $name,
                'buffer_days_before' => $details->bufferDaysBefore,
                'buffer_days_after' => $details->bufferDaysAfter,
                'colour' => $colour,
                'approval_required' => $details->approvalRequired,
            ],
        };
    }

    /**
     * @param  array<mixed>|null  $current
     * @return array<string, mixed>|ResourceProblem
     */
    private function equipmentValues(EquipmentDetails $details, ?array $current): array|ResourceProblem
    {
        $name = ResourceRules::name($details->name);
        $colour = ResourceRules::colour($details->colour);
        $keepsRoom = $current !== null && $current['room_id'] !== null && self::int($current['room_id']) === $details->roomId;
        $room = $details->roomId === null || $keepsRoom || $this->db()->table('rooms')->where('id', $details->roomId)->where('active', true)->exists();

        return match (true) {
            $name === null => ResourceProblem::InvalidName,
            ! $room => ResourceProblem::UnknownRoom,
            $colour === false => ResourceProblem::InvalidColour,
            default => ['room_id' => $details->roomId, 'name' => $name, 'colour' => $colour, 'approval_required' => $details->approvalRequired],
        };
    }

    private function parish(int $id): ?ParishSummary
    {
        foreach ($this->parishes->all() as $parish) {
            if ($parish->id === $id) {
                return $parish;
            }
        }

        return null;
    }

    private function parishOfBuilding(int $building): int
    {
        return self::int($this->db()->table('buildings')->where('id', $building)->value('parish_id'));
    }

    private function codeTaken(string $code, ?int $room): bool
    {
        return $this->db()->table('rooms')->where('short_code', $code)->when($room !== null, static fn ($query) => $query->where('id', '!=', $room))->exists();
    }

    /** The equipment group's identifier; the group is created the first time it is needed (ADR-0047 item 5). */
    private function equipmentGroup(): int
    {
        $id = $this->db()->table('room_groups')->where('only_one', RoomGroupKind::Equipment->value)->value('id');
        if ($id !== null) {
            return self::int($id);
        }
        $now = $this->clock->now();
        $this->db()->table('room_groups')->insertOrIgnore([
            'kind' => RoomGroupKind::Equipment->value,
            'only_one' => RoomGroupKind::Equipment->value,
            'name' => null,
            'display_order' => self::int($this->db()->table('room_groups')->max('display_order')) + 1,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return self::int($this->db()->table('room_groups')->where('only_one', RoomGroupKind::Equipment->value)->value('id'));
    }

    /** @param array<string, mixed> $values */
    private function insert(ResourceKind $kind, array $values): int
    {
        $now = $this->clock->now();
        $id = self::int($this->db()->table(self::table($kind))->insertGetId($values + [
            'display_order' => count($this->numbered($kind)) + 1,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
        $this->audit->record('resources.'.$kind->value.'-added', $kind->value, $id, null, $values);

        return $id;
    }

    /** @param array<string, mixed> $values */
    private function update(ResourceKind $kind, int $id, array $values): void
    {
        $row = $this->row($kind, $id);
        $before = [];
        $after = [];
        foreach ($values as $column => $value) {
            $old = is_bool($value) ? (bool) $row[$column] : (is_int($value) ? self::int($row[$column]) : $row[$column]);
            if ($old !== $value) {
                $before[$column] = $old;
                $after[$column] = $value;
            }
        }
        if ($after !== []) {
            $this->db()->table(self::table($kind))->where('id', $id)->update($after + ['updated_at' => $this->clock->now()]);
            $this->audit->record('resources.'.$kind->value.'-changed', $kind->value, $id, $before, $after);
        }
    }

    /** @return array<mixed> */
    private function row(ResourceKind $kind, int $id): array
    {
        $row = $this->db()->table(self::table($kind))->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No {$kind->value} {$id}.");
        }

        return get_object_vars($row);
    }

    /** @return array<mixed> */
    private function coupling(int $id): array
    {
        $row = $this->db()->table('room_couplings')->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No coupling {$id}.");
        }

        return get_object_vars($row);
    }

    /**
     * The rows of a kind in display order, then by code or name.
     *
     * @return list<array<mixed>>
     */
    private function ordered(ResourceKind $kind, bool $lock = false): array
    {
        $query = $this->db()->table(self::table($kind))
            ->orderByRaw('display_order IS NULL')
            ->orderBy('display_order')
            ->orderBy($kind === ResourceKind::Room ? 'short_code' : 'name')
            ->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return array_values(array_map(static fn (object $row): array => get_object_vars($row), $query->get()->all()));
    }

    /**
     * The identifiers in their current order, numbered 1 to n (ADR-0047 item 10).
     *
     * @return list<int>
     */
    private function numbered(ResourceKind $kind): array
    {
        $ids = array_map(static fn (array $row): int => self::int($row['id']), $this->ordered($kind, true));
        $this->store($kind, $ids);

        return $ids;
    }

    /** @param list<int> $ids */
    private function store(ResourceKind $kind, array $ids): void
    {
        foreach ($ids as $index => $id) {
            $this->db()->table(self::table($kind))->where('id', $id)->update(['display_order' => $index + 1]);
        }
    }

    private static function table(ResourceKind $kind): string
    {
        return self::TABLES[$kind->value];
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
