<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\CriteriaProblem;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaRules;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The criteria catalog of the current tenant (ADR-0076): the shipped attributes of the code with the
 * tenant's row for each, written the first time the catalog is read; the unique name keeps a second
 * writer from doubling a row. Every change runs in a transaction and is audited in it (ADR-0035).
 *
 * @phpstan-import-type Shipped from CriteriaDefaults
 */
final readonly class CriteriaTable implements CriteriaCatalog
{
    private const string TABLE = 'list_criteria';

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private OptionalModules $optional) {}

    public function modules(): array
    {
        return $this->optional->enabled();
    }

    public function entries(): array
    {
        $shipped = CriteriaDefaults::shipped($this->modules());
        $rows = $this->rows($shipped);
        $entries = [];
        foreach ($shipped as $name => $attribute) {
            $entries[] = self::entry($name, $attribute, $rows[$name]);
        }

        return $entries;
    }

    public function offered(array $kinds): array
    {
        return array_values(array_filter($this->entries(), static fn (Criterion $entry): bool => $entry->active && $entry->appliesTo($kinds)));
    }

    public function meaning(string $name): ?Criterion
    {
        $shipped = CriteriaDefaults::shipped($this->modules());
        if (! isset($shipped[$name])) {
            return null;
        }
        $row = $this->rows($shipped)[$name];

        return self::entry($name, $shipped[$name], ['operators' => null, 'kinds' => null] + $row);
    }

    public function change(int $id, array $operators, array $kinds): ?CriteriaProblem
    {
        return $this->db()->transaction(function () use ($id, $operators, $kinds): ?CriteriaProblem {
            [$entry, $attribute] = $this->locked($id);
            $whole = self::whole($attribute);
            $problem = CriteriaRules::check($whole, $attribute['kinds'], $operators, $kinds);
            if ($problem !== null) {
                return CriteriaProblem::from($problem);
            }
            $stored = ['operators' => CriteriaRules::stored($operators, $whole), 'kinds' => CriteriaRules::stored($kinds, $attribute['kinds'])];
            $before = ['operators' => self::operators($entry), 'kinds' => self::kinds($entry)];
            $after = ['operators' => $stored['operators'] ?? $whole, 'kinds' => $stored['kinds'] ?? $attribute['kinds']];
            if ($before !== $after) {
                $this->db()->table(self::TABLE)->where('id', $id)->update([
                    'operators' => self::json($stored['operators']),
                    'kinds' => self::json($stored['kinds']),
                    'updated_at' => $this->clock->now(),
                ]);
                $this->audit->record('criteria.changed', 'criterion', $id, ['name' => $entry->name] + $before, $after);
            }

            return null;
        });
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db()->transaction(function () use ($id, $active): void {
            [$entry] = $this->locked($id);
            if ($entry->active !== $active) {
                $this->db()->table(self::TABLE)->where('id', $id)->update(['active' => $active, 'updated_at' => $this->clock->now()]);
                $this->audit->record($active ? 'criteria.reactivated' : 'criteria.deactivated', 'criterion', $id, ['name' => $entry->name]);
            }
        });
    }

    /**
     * The entry of a row, locked, with its shipped attribute.
     *
     * @return array{Criterion, Shipped}
     */
    private function locked(int $id): array
    {
        $shipped = CriteriaDefaults::shipped($this->modules());
        $this->rows($shipped);
        $found = $this->db()->table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
        /** @var array<string, mixed> $row */
        $row = $found === null ? [] : get_object_vars($found);
        $name = is_string($row['name'] ?? null) ? $row['name'] : '';
        if (! isset($shipped[$name])) {
            throw new InvalidArgumentException("No criterion {$id}.");
        }

        return [self::entry($name, $shipped[$name], $row), $shipped[$name]];
    }

    /**
     * The tenant's rows by name; the rows the shipped catalog lacks are written first.
     *
     * @param  array<string, Shipped>  $shipped
     * @return array<string, array<string, mixed>>
     */
    private function rows(array $shipped): array
    {
        $rows = $this->read();
        $missing = array_diff(array_keys($shipped), array_keys($rows));
        if ($missing === []) {
            return $rows;
        }
        $now = $this->clock->now();
        foreach ($missing as $name) {
            $this->db()->table(self::TABLE)->insertOrIgnore(['name' => $name, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $this->read();
    }

    /** @return array<string, array<string, mixed>> */
    private function read(): array
    {
        $rows = [];
        foreach ($this->db()->table(self::TABLE)->get()->all() as $row) {
            /** @var array<string, mixed> $values */
            $values = get_object_vars($row);
            if (is_string($values['name'] ?? null)) {
                $rows[$values['name']] = $values;
            }
        }

        return $rows;
    }

    /**
     * @param  Shipped  $attribute
     * @param  array<string, mixed>  $row
     */
    private static function entry(string $name, array $attribute, array $row): Criterion
    {
        $whole = self::whole($attribute);

        return new Criterion(
            is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            $name,
            CriterionType::from($attribute['type']),
            array_map(Operator::from(...), CriteriaRules::offered($whole, self::list($row['operators'] ?? null))),
            array_map(Operator::from(...), $whole),
            array_map(BookingKind::from(...), CriteriaRules::offered($attribute['kinds'], self::list($row['kinds'] ?? null))),
            array_map(BookingKind::from(...), $attribute['kinds']),
            $attribute['section'],
            $attribute['reference'],
            (bool) ($row['active'] ?? false),
            CriteriaValues::of($name),
        );
    }

    /**
     * The operators an attribute takes, by name: its type's set, or the fewer it ships with.
     *
     * @param  Shipped  $attribute
     * @return list<string>
     */
    private static function whole(array $attribute): array
    {
        return $attribute['operators'] ?? array_map(static fn (Operator $operator): string => $operator->value, CriterionType::from($attribute['type'])->operators());
    }

    /** @return list<string> */
    private static function operators(Criterion $entry): array
    {
        return array_map(static fn (Operator $operator): string => $operator->value, $entry->operators);
    }

    /** @return list<string> */
    private static function kinds(Criterion $entry): array
    {
        return array_map(static fn (BookingKind $kind): string => $kind->value, $entry->kinds);
    }

    /** @return ?list<string> a stored choice, or null for "as shipped" */
    private static function list(mixed $stored): ?array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($decoded) ? array_values(array_filter($decoded, is_string(...))) : null;
    }

    /** @param ?list<string> $values */
    private static function json(?array $values): ?string
    {
        return $values === null ? null : json_encode($values, JSON_THROW_ON_ERROR);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
