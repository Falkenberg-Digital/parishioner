<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\AbsenceProblem;
use App\Modules\People\Contracts\AbsenceReach;
use App\Modules\People\Contracts\AbsenceRecord;
use App\Modules\People\Contracts\AbsenceRefusal;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\People\Domain\AbsenceRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * The `absences` and `absence_ranges` tables of the current tenant (ADR-0093 items 3, 4, 7 and 8).
 * An account reads and keeps every absence of a staff group that names it as a keeper, and its own
 * person's absences in the groups that person belongs to. Recording, changing and withdrawing run in
 * a transaction and are audited with ids only, never the type or the days.
 */
final readonly class AbsenceTable implements AbsenceBook, Absences
{
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private AbsenceSetupTable $setup) {}

    public function reach(int $account): AbsenceReach
    {
        $kept = self::ids($this->db()->table('staff_group_keepers')->where('account_id', $account)->orderBy('staff_group_id')->pluck('staff_group_id')->all());
        $person = $this->db()->table('accounts')->where('id', $account)->value('person_id');
        $person = is_numeric($person) ? (int) $person : null;
        $own = $person === null ? [] : self::ids($this->db()->table('staff_group_members')->where('person_id', $person)->orderBy('staff_group_id')->pluck('staff_group_id')->all());

        return new AbsenceReach($kept, $person, $own);
    }

    public function record(AbsenceDraft $draft, int $account): int|AbsenceRefusal
    {
        $reach = $this->reach($account);
        if (! $reach->keeps($draft->group, $draft->person)) {
            return new AbsenceRefusal(['person' => AbsenceProblem::NotAllowed]);
        }

        return $this->db()->transaction(function () use ($draft, $account): int|AbsenceRefusal {
            $checked = $this->check($draft, null);
            if ($checked instanceof AbsenceRefusal) {
                return $checked;
            }
            $now = $this->clock->now();
            try {
                $id = self::int($this->db()->table('absences')->insertGetId([
                    'person_id' => $draft->person,
                    'staff_group_id' => $draft->group,
                    'absence_type_id' => $draft->type,
                    'first_day' => $checked[0][0],
                    'last_day' => self::last($checked),
                    'ranges_key' => AbsenceRules::key($checked),
                    'recorded_by' => $account,
                    'recorded_at' => $now,
                    'updated_by' => $account,
                    'updated_at' => $now,
                ]));
            } catch (UniqueConstraintViolationException) {
                return new AbsenceRefusal(['ranges' => AbsenceProblem::Duplicate]);
            }
            $this->storeRanges($id, $checked);
            $this->audit->record('absences.recorded', 'absence', $id, null, ['person' => $draft->person, 'group' => $draft->group]);

            return $id;
        });
    }

    public function change(int $absence, AbsenceDraft $draft, int $account): ?AbsenceRefusal
    {
        $reach = $this->reach($account);

        return $this->db()->transaction(function () use ($absence, $draft, $account, $reach): ?AbsenceRefusal {
            $row = $this->row($absence);
            if (! $reach->keeps($row['group'], $row['person']) || ! $reach->keeps($draft->group, $draft->person)) {
                return new AbsenceRefusal(['person' => AbsenceProblem::NotAllowed]);
            }
            $checked = $this->check($draft, $row['type']);
            if ($checked instanceof AbsenceRefusal) {
                return $checked;
            }
            try {
                $this->db()->table('absences')->where('id', $absence)->update([
                    'person_id' => $draft->person,
                    'staff_group_id' => $draft->group,
                    'absence_type_id' => $draft->type,
                    'first_day' => $checked[0][0],
                    'last_day' => self::last($checked),
                    'ranges_key' => AbsenceRules::key($checked),
                    'updated_by' => $account,
                    'updated_at' => $this->clock->now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return new AbsenceRefusal(['ranges' => AbsenceProblem::Duplicate]);
            }
            $this->db()->table('absence_ranges')->where('absence_id', $absence)->delete();
            $this->storeRanges($absence, $checked);
            $this->audit->record('absences.changed', 'absence', $absence, ['person' => $row['person'], 'group' => $row['group']], ['person' => $draft->person, 'group' => $draft->group]);

            return null;
        });
    }

    public function withdraw(int $absence, int $account): bool
    {
        $reach = $this->reach($account);

        return $this->db()->transaction(function () use ($absence, $reach): bool {
            $row = $this->row($absence);
            if (! $reach->keeps($row['group'], $row['person'])) {
                return false;
            }
            $this->db()->table('absences')->where('id', $absence)->delete();
            $this->audit->record('absences.withdrawn', 'absence', $absence, ['person' => $row['person'], 'group' => $row['group']]);

            return true;
        });
    }

    public function find(int $absence, int $account): ?AbsenceRecord
    {
        $reach = $this->reach($account);
        $found = $this->records($this->db()->table('absences')->where('absences.id', $absence), $reach);

        return $found[0] ?? null;
    }

    public function between(array $groups, string $first, string $last, int $account): array
    {
        $reach = $this->reach($account);
        $groups = array_values(array_filter($groups, $reach->reads(...)));
        if ($groups === []) {
            return [];
        }

        return $this->records($this->db()->table('absences')
            ->whereIn('absences.staff_group_id', $groups)
            ->where('absences.first_day', '<=', $last)
            ->where('absences.last_day', '>=', $first), $reach);
    }

    public function members(array $groups, bool $archived, int $account): array
    {
        $reach = $this->reach($account);
        $members = [];
        foreach ($groups as $group) {
            if (! $reach->reads($group)) {
                continue;
            }
            $rows = $this->db()->table('staff_group_members')
                ->join('people', 'people.id', '=', 'staff_group_members.person_id')
                ->where('staff_group_members.staff_group_id', $group)
                ->when(! $archived, static fn ($query) => $query->where('people.archived', false))
                ->when(! in_array($group, $reach->kept, true), static fn ($query) => $query->where('people.id', $reach->person ?? 0))
                ->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id')
                ->get(['people.id', 'people.first_name', 'people.last_name'])->all();
            $members[$group] = [];
            foreach ($rows as $row) {
                $members[$group][self::int($row->id)] = new PersonName(self::text($row->first_name), self::text($row->last_name));
            }
        }

        return $members;
    }

    public function groups(int $account): array
    {
        $reach = $this->reach($account);
        $groups = [];
        foreach ($this->setup->entries(SetupKind::StaffGroup) as $entry) {
            if ($entry->active && $reach->reads($entry->id)) {
                $groups[] = new StaffGroup($entry->id, self::label('staff_groups', $entry->name, $entry->shipped));
            }
        }

        return $groups;
    }

    public function groupsOf(int $person): array
    {
        return self::ids($this->db()->table('staff_group_members')->where('person_id', $person)->orderBy('staff_group_id')->pluck('staff_group_id')->all());
    }

    public function during(array $groups, string $first, string $last, int $account): array
    {
        $entries = [];
        foreach ($this->between($groups, $first, $last, $account) as $record) {
            foreach ($record->ranges as [$from, $until]) {
                if ($from <= $last && $until >= $first) {
                    $entries[] = new AbsenceEntry($record->id, $record->group, $record->person, $record->name, $record->typeLabel, $from, $until);
                }
            }
        }
        usort($entries, static fn (AbsenceEntry $a, AbsenceEntry $b): int => [array_search($a->group, $groups, true), $a->first, $a->name, $a->absence] <=> [array_search($b->group, $groups, true), $b->first, $b->name, $b->absence]);

        return $entries;
    }

    /**
     * The ranges of a draft in order, or every refused field (ADR-0093 item 4).
     *
     * @return list<array{0: string, 1: string}>|AbsenceRefusal
     */
    private function check(AbsenceDraft $draft, ?int $keptType): array|AbsenceRefusal
    {
        $problems = [];
        $group = $this->db()->table('staff_groups')->where('id', $draft->group)->first(['active']);
        if ($group === null) {
            $problems['group'] = AbsenceProblem::UnknownGroup;
        } elseif (! $this->db()->table('staff_group_members')->where('staff_group_id', $draft->group)->where('person_id', $draft->person)->exists()) {
            $problems['person'] = AbsenceProblem::NotMember;
        }
        $type = $this->db()->table('absence_types')->where('id', $draft->type)->first(['active']);
        if ($type === null) {
            $problems['type'] = AbsenceProblem::UnknownType;
        } elseif (! (bool) $type->active && $draft->type !== $keptType) {
            $problems['type'] = AbsenceProblem::InactiveType;
        }
        $ranges = AbsenceRules::ranges($draft->ranges);
        foreach ($ranges['problems'] as $field => $problem) {
            $problems[$field] = AbsenceProblem::from($problem);
        }

        return $problems === [] ? $ranges['ranges'] : new AbsenceRefusal($problems);
    }

    /**
     * The readable absences a query selects, with their ranges, by group, first day and name.
     *
     * @return list<AbsenceRecord>
     */
    private function records(Builder $query, AbsenceReach $reach): array
    {
        $rows = $query
            ->join('people', 'people.id', '=', 'absences.person_id')
            ->join('absence_types', 'absence_types.id', '=', 'absences.absence_type_id')
            ->where(static function (Builder $query) use ($reach): void {
                $query->whereIn('absences.staff_group_id', $reach->kept === [] ? [0] : $reach->kept);
                if ($reach->person !== null && $reach->own !== []) {
                    $query->orWhere(static function (Builder $query) use ($reach): void {
                        $query->where('absences.person_id', $reach->person)->whereIn('absences.staff_group_id', $reach->own);
                    });
                }
            })
            ->orderBy('absences.staff_group_id')->orderBy('absences.first_day')->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('absences.id')
            ->get([
                'absences.id', 'absences.person_id', 'absences.staff_group_id', 'absences.absence_type_id',
                'absences.recorded_by', 'absences.recorded_at', 'absences.updated_by', 'absences.updated_at',
                'people.first_name', 'people.last_name', 'absence_types.name AS type_name', 'absence_types.shipped_key AS type_key',
            ])->all();
        if ($rows === []) {
            return [];
        }
        $ranges = [];
        foreach ($this->db()->table('absence_ranges')->whereIn('absence_id', array_map(static fn (object $row): int => self::int($row->id), $rows))->orderBy('absence_id')->orderBy('position')->get()->all() as $range) {
            $ranges[self::int($range->absence_id)][] = [self::day($range->first_day), self::day($range->last_day)];
        }

        return array_values(array_map(static fn (object $row): AbsenceRecord => new AbsenceRecord(
            self::int($row->id),
            self::int($row->person_id),
            (new PersonName(self::text($row->first_name), self::text($row->last_name)))->display(),
            self::int($row->staff_group_id),
            self::int($row->absence_type_id),
            self::label('absence_types', self::nullableText($row->type_name), self::nullableText($row->type_key)),
            $ranges[self::int($row->id)] ?? [],
            is_numeric($row->recorded_by) ? (int) $row->recorded_by : null,
            self::text($row->recorded_at),
            is_numeric($row->updated_by) ? (int) $row->updated_by : null,
            self::text($row->updated_at),
        ), $rows));
    }

    /** @param list<array{0: string, 1: string}> $ranges */
    private function storeRanges(int $absence, array $ranges): void
    {
        $this->db()->table('absence_ranges')->insert(array_map(
            static fn (int $position, array $range): array => ['absence_id' => $absence, 'position' => $position + 1, 'first_day' => $range[0], 'last_day' => $range[1]],
            array_keys($ranges),
            $ranges,
        ));
    }

    /** @return array{person: int, group: int, type: int} */
    private function row(int $absence): array
    {
        $row = $this->db()->table('absences')->where('id', $absence)->lockForUpdate()->first(['person_id', 'staff_group_id', 'absence_type_id']);
        if ($row === null) {
            throw new InvalidArgumentException("No absence {$absence}.");
        }
        $fields = get_object_vars($row);

        return ['person' => self::int($fields['person_id'] ?? null), 'group' => self::int($fields['staff_group_id'] ?? null), 'type' => self::int($fields['absence_type_id'] ?? null)];
    }

    /** The name a reader sees for a staff group or an absence type (ADR-0093 item 1). */
    private static function label(string $kind, ?string $name, ?string $shipped): string
    {
        $label = $name ?? ($shipped === null ? '' : __($kind.'.shipped.'.$shipped));

        return is_string($label) ? $label : '';
    }

    /** @param list<array{0: string, 1: string}> $ranges */
    private static function last(array $ranges): string
    {
        return max(['', ...array_map(static fn (array $range): string => $range[1], $ranges)]);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    /**
     * @param  array<mixed>  $values
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        return array_values(array_map(self::int(...), $values));
    }

    private static function day(mixed $value): string
    {
        return substr(self::text($value), 0, 10);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function nullableText(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
