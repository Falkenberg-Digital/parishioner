<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\ResourceRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Database\DisplayOrder;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The role, service, block reason, rental status, publication area, print channel and advertising
 * channel catalogs of the current tenant (ADR-0049, ADR-0057, ADR-0063, ADR-0098). The defaults are written the first
 * time a catalog is read or changed; their unique keys keep a second writer from doubling them.
 * Every change runs in a transaction and is audited in it (ADR-0035).
 */
final readonly class CatalogTable implements BookingCatalogs
{
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function entries(CatalogKind $kind): array
    {
        $this->defaults($kind);

        return array_map(static fn (array $row): CatalogEntry => new CatalogEntry(
            self::int($row['id']),
            $kind,
            self::optional($row['default_key']),
            self::optional($row['name']),
            (bool) $row['active'],
            $kind === CatalogKind::Service ? ServiceCarries::from(is_string($row['carries'] ?? null) ? $row['carries'] : '') : null,
            $kind === CatalogKind::PublicationArea ? AreaLayer::from(is_string($row['layer'] ?? null) ? $row['layer'] : '') : null,
            $kind === CatalogKind::PublicationArea && is_numeric($row['parent_id'] ?? null) ? (int) $row['parent_id'] : null,
        ), self::order($kind)->rows($this->db()));
    }

    public function addRole(string $name): int|CatalogProblem
    {
        return $this->add(CatalogKind::Role, $name, []);
    }

    public function addService(string $name, ServiceCarries $carries): int|CatalogProblem
    {
        return $this->add(CatalogKind::Service, $name, ['carries' => $carries->value]);
    }

    public function addEntry(CatalogKind $kind, string $name): int|CatalogProblem
    {
        if (! in_array($kind, [CatalogKind::BlockReason, CatalogKind::RentalStatus, CatalogKind::PrintChannel, CatalogKind::AdvertisingChannel], true)) {
            throw new InvalidArgumentException("Entries of {$kind->value} are added on their own.");
        }

        return $this->add($kind, $name, []);
    }

    public function addArea(string $name, AreaLayer $layer, ?int $parent): int|CatalogProblem
    {
        if ($parent !== null) {
            $above = $this->db()->table('publication_areas')->where('id', $parent)->first(['layer', 'parent_id', 'active']);
            if ($above === null || ($above->layer ?? null) !== $layer->value || ($above->parent_id ?? null) !== null || ! (bool) ($above->active ?? false)) {
                return CatalogProblem::InvalidParent;
            }
        }

        return $this->add(CatalogKind::PublicationArea, $name, ['layer' => $layer->value] + ($parent === null ? [] : ['parent_id' => $parent]));
    }

    public function rename(CatalogKind $kind, int $id, string $name): ?CatalogProblem
    {
        $stored = ResourceRules::name($name);
        if ($stored === null) {
            return CatalogProblem::InvalidName;
        }
        $this->defaults($kind);

        return $this->db()->transaction(function () use ($kind, $id, $stored): ?CatalogProblem {
            $row = $this->row($kind, $id);
            if ($this->taken($kind, $stored, $id, $row)) {
                return CatalogProblem::NameTaken;
            }
            if ($row['name'] !== $stored) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['name' => $stored, 'updated_at' => $this->clock->now()]);
                $this->audit->record('catalogs.'.$kind->value.'-renamed', $kind->value, $id, ['name' => $row['name'], 'key' => $row['default_key']], ['name' => $stored]);
            }

            return null;
        });
    }

    public function setCarries(int $service, ServiceCarries $carries): void
    {
        $this->defaults(CatalogKind::Service);
        $this->db()->transaction(function () use ($service, $carries): void {
            $row = $this->row(CatalogKind::Service, $service);
            if ($row['carries'] !== $carries->value) {
                $this->db()->table('services')->where('id', $service)->update(['carries' => $carries->value, 'updated_at' => $this->clock->now()]);
                $this->audit->record('catalogs.service-changed', 'service', $service, ['carries' => $row['carries']], ['carries' => $carries->value]);
            }
        });
    }

    public function setActive(CatalogKind $kind, int $id, bool $active): ?CatalogProblem
    {
        $this->defaults($kind);

        return $this->db()->transaction(function () use ($kind, $id, $active): ?CatalogProblem {
            $row = $this->row($kind, $id);
            if (! $active && $kind === CatalogKind::RentalStatus && $row['default_key'] === CatalogDefaults::RELEASED) {
                return CatalogProblem::Needed;
            }
            if ((bool) $row['active'] !== $active) {
                $this->db()->table(self::table($kind))->where('id', $id)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
                $this->audit->record('catalogs.'.$kind->value.($active ? '-reactivated' : '-deactivated'), $kind->value, $id);
            }

            return null;
        });
    }

    public function move(CatalogKind $kind, int $id, int $step): void
    {
        $this->defaults($kind);
        $this->db()->transaction(function () use ($kind, $id, $step): void {
            $this->row($kind, $id);
            $moved = self::order($kind)->move($this->db(), $id, $step);
            if ($moved !== null) {
                $this->audit->record('catalogs.'.$kind->value.'-moved', $kind->value, $id, ['position' => $moved[0]], ['position' => $moved[1]]);
            }
        });
    }

    /** @param array<string, string|int> $extra */
    private function add(CatalogKind $kind, string $name, array $extra): int|CatalogProblem
    {
        $stored = ResourceRules::name($name);
        if ($stored === null) {
            return CatalogProblem::InvalidName;
        }
        $this->defaults($kind);

        return $this->db()->transaction(function () use ($kind, $stored, $extra): int|CatalogProblem {
            if ($this->taken($kind, $stored, null, $extra)) {
                return CatalogProblem::NameTaken;
            }
            $now = $this->clock->now();
            $values = ['name' => $stored] + $extra;
            $id = self::int($this->db()->table(self::table($kind))->insertGetId($values + [
                'display_order' => self::order($kind)->next($this->db()),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->audit->record('catalogs.'.$kind->value.'-added', $kind->value, $id, null, $values);

            return $id;
        });
    }

    /** Writes the shipped entries a catalog lacks, in their order, once (ADR-0049 item 2). */
    private function defaults(CatalogKind $kind): void
    {
        $table = self::table($kind);
        $shipped = match ($kind) {
            CatalogKind::Role => array_fill_keys(CatalogDefaults::ROLES, []),
            CatalogKind::Service => array_map(static fn (string $carries): array => ['carries' => $carries], CatalogDefaults::SERVICES),
            CatalogKind::BlockReason => array_fill_keys(CatalogDefaults::BLOCK_REASONS, []),
            CatalogKind::RentalStatus => array_fill_keys(CatalogDefaults::RENTAL_STATUSES, []),
            CatalogKind::PublicationArea, CatalogKind::PrintChannel, CatalogKind::AdvertisingChannel => [],
        };
        if ($this->db()->table($table)->whereNotNull('default_key')->count() >= count($shipped)) {
            return;
        }
        $now = $this->clock->now();
        $position = 0;
        foreach ($shipped as $key => $extra) {
            $this->db()->table($table)->insertOrIgnore(['default_key' => $key, 'name' => null, 'display_order' => ++$position, 'active' => true, 'created_at' => $now, 'updated_at' => $now] + $extra);
        }
    }

    /**
     * Whether another entry has the name; a publication area is compared with the areas beside it,
     * those of its layer under the same area (ADR-0063 item 2).
     *
     * @param  array<string, mixed>  $beside  the layer and the parent of the area
     */
    private function taken(CatalogKind $kind, string $name, ?int $except, array $beside): bool
    {
        $names = $this->db()->table(self::table($kind))
            ->whereNotNull('name')
            ->when($kind === CatalogKind::PublicationArea, static fn ($query) => $query->where('layer', $beside['layer'] ?? null)->where('parent_id', $beside['parent_id'] ?? null))
            ->when($except !== null, static fn ($query) => $query->where('id', '!=', $except))
            ->lockForUpdate()
            ->pluck('name')
            ->all();

        return CatalogDefaults::taken($name, array_values(array_filter($names, is_string(...))));
    }

    /** @return array<string, mixed> */
    private function row(CatalogKind $kind, int $id): array
    {
        $row = $this->db()->table(self::table($kind))->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No {$kind->value} {$id}.");
        }

        /** @var array<string, mixed> */
        return get_object_vars($row);
    }

    private static function order(CatalogKind $kind): DisplayOrder
    {
        return new DisplayOrder(self::table($kind));
    }

    private static function table(CatalogKind $kind): string
    {
        return match ($kind) {
            CatalogKind::Role => 'roles',
            CatalogKind::Service => 'services',
            CatalogKind::BlockReason => 'block_reasons',
            CatalogKind::RentalStatus => 'rental_statuses',
            CatalogKind::PublicationArea => 'publication_areas',
            CatalogKind::PrintChannel => 'print_channels',
            CatalogKind::AdvertisingChannel => 'advertising_channels',
        };
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
