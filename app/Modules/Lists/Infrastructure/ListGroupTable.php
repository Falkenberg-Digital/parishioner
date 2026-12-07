<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroupDefault;
use App\Modules\Lists\Contracts\ListGroupProblem;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Domain\ListGroupRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Database\DisplayOrder;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The list groups of the current tenant (ADR-0076 item 10). The shipped groups are written the first
 * time the groups are read or changed; their unique keys keep a second writer from doubling them.
 * Every change runs in a transaction and is audited in it (ADR-0035).
 */
final readonly class ListGroupTable implements ListGroups
{
    private const string TABLE = 'list_groups';

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function groups(): array
    {
        $this->defaults();

        return array_map(static fn (array $row): ListGroup => new ListGroup(
            is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            ListGroupDefault::tryFrom(is_string($row['default_key'] ?? null) ? $row['default_key'] : ''),
            is_string($row['name'] ?? null) ? $row['name'] : null,
            (bool) ($row['active'] ?? false),
        ), $this->order()->rows($this->db()));
    }

    public function add(string $name): int|ListGroupProblem
    {
        $stored = ListGroupRules::name($name);
        if ($stored === null) {
            return ListGroupProblem::InvalidName;
        }
        $this->defaults();

        return $this->db()->transaction(function () use ($stored): int|ListGroupProblem {
            if ($this->taken($stored, null)) {
                return ListGroupProblem::NameTaken;
            }
            $now = $this->clock->now();
            $id = $this->db()->table(self::TABLE)->insertGetId([
                'name' => $stored,
                'display_order' => $this->order()->next($this->db()),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->audit->record('list_groups.added', 'list_group', $id, null, ['name' => $stored]);

            return $id;
        });
    }

    public function rename(int $id, string $name): ?ListGroupProblem
    {
        $stored = ListGroupRules::name($name);
        if ($stored === null) {
            return ListGroupProblem::InvalidName;
        }
        $this->defaults();

        return $this->db()->transaction(function () use ($id, $stored): ?ListGroupProblem {
            $row = $this->row($id);
            if ($this->taken($stored, $id)) {
                return ListGroupProblem::NameTaken;
            }
            if ($row['name'] !== $stored) {
                $this->db()->table(self::TABLE)->where('id', $id)->update(['name' => $stored, 'updated_at' => $this->clock->now()]);
                $this->audit->record('list_groups.renamed', 'list_group', $id, ['name' => $row['name'], 'key' => $row['default_key']], ['name' => $stored]);
            }

            return null;
        });
    }

    public function setActive(int $id, bool $active): ?ListGroupProblem
    {
        $this->defaults();

        return $this->db()->transaction(function () use ($id, $active): ?ListGroupProblem {
            $row = $this->row($id);
            if (! $active && $row['default_key'] === ListGroupDefault::Other->value) {
                return ListGroupProblem::Needed;
            }
            if ((bool) $row['active'] !== $active) {
                $this->db()->table(self::TABLE)->where('id', $id)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
                $this->audit->record($active ? 'list_groups.reactivated' : 'list_groups.deactivated', 'list_group', $id);
            }

            return null;
        });
    }

    public function move(int $id, int $step): void
    {
        $this->defaults();
        $this->db()->transaction(function () use ($id, $step): void {
            $this->row($id);
            $moved = $this->order()->move($this->db(), $id, $step);
            if ($moved !== null) {
                $this->audit->record('list_groups.moved', 'list_group', $id, ['position' => $moved[0]], ['position' => $moved[1]]);
            }
        });
    }

    /** Writes the shipped groups the table lacks, in their order, once. */
    private function defaults(): void
    {
        $shipped = ListGroupDefault::cases();
        if ($this->db()->table(self::TABLE)->whereNotNull('default_key')->count() >= count($shipped)) {
            return;
        }
        $now = $this->clock->now();
        foreach ($shipped as $position => $default) {
            $this->db()->table(self::TABLE)->insertOrIgnore(['default_key' => $default->value, 'name' => null, 'display_order' => $position + 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Whether another group has the name. */
    private function taken(string $name, ?int $except): bool
    {
        $names = $this->db()->table(self::TABLE)
            ->whereNotNull('name')
            ->when($except !== null, static fn ($query) => $query->where('id', '!=', $except))
            ->lockForUpdate()
            ->pluck('name')
            ->all();

        return ListGroupRules::taken($name, array_values(array_filter($names, is_string(...))));
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        $row = $this->db()->table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No list group {$id}.");
        }

        /** @var array<string, mixed> */
        return get_object_vars($row);
    }

    private function order(): DisplayOrder
    {
        return new DisplayOrder(self::TABLE);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
