<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishListener;
use App\Modules\Accounts\Contracts\ParishProblem;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\RegionSummary;
use App\Modules\Accounts\Domain\ParishNames;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/** The `parishes` and `regions` tables of the current tenant (ADR-0034 item 2, ADR-0039); every change is audited (ADR-0035). */
final readonly class ParishTable implements Parishes
{
    private const string PARISHES = 'parishes';

    private const string REGIONS = 'regions';

    /** @param iterable<ParishListener> $listeners hear of every parish added, in its transaction (ADR-0092 item 3) */
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private iterable $listeners = []) {}

    public function all(): array
    {
        $parishes = [];
        foreach ($this->ordered(self::PARISHES, ['id', 'name', 'short_code', 'active', 'region_id']) as $row) {
            $parishes[] = new ParishSummary(self::int($row['id']), self::text($row['name']), self::text($row['short_code']), (bool) $row['active'], $row['region_id'] === null ? null : self::int($row['region_id']));
        }

        return $parishes;
    }

    public function regions(): array
    {
        $regions = [];
        foreach ($this->ordered(self::REGIONS, ['id', 'name', 'active']) as $row) {
            $regions[] = new RegionSummary(self::int($row['id']), self::text($row['name']), (bool) $row['active']);
        }

        return $regions;
    }

    public function add(string $name, string $shortCode, ?int $region = null): int|ParishProblem
    {
        $name = ParishNames::name($name);
        $code = ParishNames::shortCode($shortCode);
        if ($name === null) {
            return ParishProblem::InvalidName;
        }
        if ($code === null) {
            return ParishProblem::InvalidShortCode;
        }

        return $this->db()->transaction(function () use ($name, $code, $region): int|ParishProblem {
            if ($region !== null && ! $this->exists(self::REGIONS, $region)) {
                return ParishProblem::UnknownRegion;
            }
            if ($this->db()->table(self::PARISHES)->where('short_code', $code)->exists()) {
                return ParishProblem::ShortCodeTaken;
            }
            $now = $this->clock->now();
            $id = self::int($this->db()->table(self::PARISHES)->insertGetId([
                'name' => $name,
                'short_code' => $code,
                'region_id' => $region,
                'display_order' => $this->nextOrder(self::PARISHES),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->audit->record('parishes.added', 'parish', $id, null, ['name' => $name, 'short_code' => $code, 'region' => $region]);
            foreach ($this->listeners as $listener) {
                $listener->parishAdded($id);
            }

            return $id;
        });
    }

    public function change(int $parish, string $name, ?int $region): ?ParishProblem
    {
        $name = ParishNames::name($name);
        if ($name === null) {
            return ParishProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($parish, $name, $region): ?ParishProblem {
            $row = $this->row(self::PARISHES, $parish);
            if ($region !== null && ! $this->exists(self::REGIONS, $region)) {
                return ParishProblem::UnknownRegion;
            }
            $before = ['name' => $row['name'], 'region' => $row['region_id'] === null ? null : self::int($row['region_id'])];
            $after = ['name' => $name, 'region' => $region];
            if ($before !== $after) {
                $this->db()->table(self::PARISHES)->where('id', $parish)->update(['name' => $name, 'region_id' => $region, 'updated_at' => $this->clock->now()]);
                $this->audit->record('parishes.changed', 'parish', $parish, $before, $after);
            }

            return null;
        });
    }

    public function setActive(int $parish, bool $active): ?ParishProblem
    {
        return $this->db()->transaction(function () use ($parish, $active): ?ParishProblem {
            $row = $this->row(self::PARISHES, $parish);
            if ((bool) $row['active'] === $active) {
                return null;
            }
            if (! $active && $this->db()->table(self::PARISHES)->where('active', true)->lockForUpdate()->count() <= 1) {
                return ParishProblem::LastActiveParish;
            }
            $this->db()->table(self::PARISHES)->where('id', $parish)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
            $this->audit->record($active ? 'parishes.reactivated' : 'parishes.deactivated', 'parish', $parish);

            return null;
        });
    }

    public function move(int $parish, int $step): void
    {
        $this->reorder(self::PARISHES, $parish, $step, 'parishes.moved', 'parish');
    }

    public function addRegion(string $name): int|ParishProblem
    {
        $name = ParishNames::name($name);
        if ($name === null) {
            return ParishProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($name): int|ParishProblem {
            if ($this->db()->table(self::REGIONS)->where('name', $name)->exists()) {
                return ParishProblem::RegionNameTaken;
            }
            $now = $this->clock->now();
            $id = self::int($this->db()->table(self::REGIONS)->insertGetId([
                'name' => $name,
                'display_order' => $this->nextOrder(self::REGIONS),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->audit->record('regions.added', 'region', $id, null, ['name' => $name]);

            return $id;
        });
    }

    public function renameRegion(int $region, string $name): ?ParishProblem
    {
        $name = ParishNames::name($name);
        if ($name === null) {
            return ParishProblem::InvalidName;
        }

        return $this->db()->transaction(function () use ($region, $name): ?ParishProblem {
            $row = $this->row(self::REGIONS, $region);
            if ($row['name'] === $name) {
                return null;
            }
            if ($this->db()->table(self::REGIONS)->where('name', $name)->where('id', '!=', $region)->exists()) {
                return ParishProblem::RegionNameTaken;
            }
            $this->db()->table(self::REGIONS)->where('id', $region)->update(['name' => $name, 'updated_at' => $this->clock->now()]);
            $this->audit->record('regions.renamed', 'region', $region, ['name' => $row['name']], ['name' => $name]);

            return null;
        });
    }

    public function setRegionActive(int $region, bool $active): void
    {
        $this->db()->transaction(function () use ($region, $active): void {
            if ((bool) $this->row(self::REGIONS, $region)['active'] !== $active) {
                $this->db()->table(self::REGIONS)->where('id', $region)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
                $this->audit->record($active ? 'regions.reactivated' : 'regions.deactivated', 'region', $region);
            }
        });
    }

    public function moveRegion(int $region, int $step): void
    {
        $this->reorder(self::REGIONS, $region, $step, 'regions.moved', 'region');
    }

    /** Swaps an entry with its neighbour in the order (ADR-0039 item 7). */
    private function reorder(string $table, int $id, int $step, string $action, string $subject): void
    {
        if ($step !== -1 && $step !== 1) {
            throw new InvalidArgumentException('An entry moves one place at a time.');
        }
        $this->db()->transaction(function () use ($table, $id, $step, $action, $subject): void {
            $this->row($table, $id);
            $ids = $this->numbered($table);
            $from = (int) array_search($id, $ids, true);
            $to = $from + $step;
            if ($to < 0 || $to >= count($ids)) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->store($table, array_values($ids));
            $this->audit->record($action, $subject, $id, ['position' => $from + 1], ['position' => $to + 1]);
        });
    }

    /**
     * @param  list<string>  $columns
     * @return list<array<mixed>>
     */
    private function ordered(string $table, array $columns, bool $lock = false): array
    {
        $query = $this->db()->table($table)->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('name')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return array_values(array_map(static fn (object $row): array => get_object_vars($row), $query->get($columns)->all()));
    }

    /** @return array<mixed> */
    private function row(string $table, int $id): array
    {
        $row = $this->db()->table($table)->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No row {$id} in {$table}.");
        }

        return get_object_vars($row);
    }

    private function exists(string $table, int $id): bool
    {
        return $this->db()->table($table)->where('id', $id)->exists();
    }

    /** Numbers the entries 1 to n in their current order and returns the next number. */
    private function nextOrder(string $table): int
    {
        $ids = $this->numbered($table);

        return count($ids) + 1;
    }

    /**
     * The identifiers in their current order, numbered 1 to n, so an order that was never set
     * becomes the one selectors showed (ADR-0039 item 7).
     *
     * @return list<int>
     */
    private function numbered(string $table): array
    {
        $ids = array_map(static fn (array $row): int => self::int($row['id']), $this->ordered($table, ['id'], true));
        $this->store($table, $ids);

        return $ids;
    }

    /** @param list<int> $ids */
    private function store(string $table, array $ids): void
    {
        foreach ($ids as $index => $id) {
            $this->db()->table($table)->where('id', $id)->update(['display_order' => $index + 1]);
        }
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
}
