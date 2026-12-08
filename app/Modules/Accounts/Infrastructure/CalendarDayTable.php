<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDayProblem;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Domain\CalendarDayRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * The `calendar_day_entries` table of the current tenant (FR-ADM-025, ADR-0067); every change is
 * audited (ADR-0035), a holiday as `holidays.*` and a print channel date as `print_dates.*`
 * (ADR-0098 item 5).
 */
final readonly class CalendarDayTable implements CalendarDays
{
    private const string TABLE = 'calendar_day_entries';

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function all(): array
    {
        return $this->entries($this->db()->table(self::TABLE));
    }

    public function on(array $dates, array $kinds, array $parishes): array
    {
        if ($dates === [] || $kinds === []) {
            return [];
        }

        return $this->entries($this->db()->table(self::TABLE)
            ->whereIn('day', $dates)
            ->whereIn('kind', array_map(static fn (CalendarDayKind $kind): string => $kind->value, $kinds))
            ->where(static fn (Builder $query): Builder => $query->whereNull('parish_id')->orWhereIn('parish_id', $parishes)));
    }

    /** @return list<CalendarDay> by date, kind, label and number */
    private function entries(Builder $query): array
    {
        $entries = [];
        foreach ($query->orderBy('day')->orderBy('kind')->orderBy('label')->orderBy('id')->get() as $row) {
            $entries[] = new CalendarDay(
                self::int($row->id ?? null),
                CalendarDayKind::from(self::text($row->kind ?? null)),
                substr(self::text($row->day ?? null), 0, 10),
                self::text($row->label ?? null),
                is_string($row->colour ?? null) ? $row->colour : null,
                is_numeric($row->parish_id ?? null) ? (int) $row->parish_id : null,
                is_numeric($row->print_channel_id ?? null) ? (int) $row->print_channel_id : null,
            );
        }

        return $entries;
    }

    public function labels(array $dates, array $kinds, array $parishes): array
    {
        if ($dates === [] || $kinds === []) {
            return [];
        }
        $rows = $this->db()->table(self::TABLE)
            ->whereIn('day', $dates)
            ->whereIn('kind', array_map(static fn (CalendarDayKind $kind): string => $kind->value, $kinds))
            ->where(static fn (Builder $query): Builder => $query->whereNull('parish_id')->orWhereIn('parish_id', $parishes))
            ->orderBy('day')->orderBy('kind')->orderBy('label')->orderBy('id')
            ->get(['day', 'label']);
        $labels = [];
        foreach ($rows as $row) {
            $day = substr(self::text($row->day ?? null), 0, 10);
            $label = self::text($row->label ?? null);
            if (! in_array($label, $labels[$day] ?? [], true)) {
                $labels[$day][] = $label;
            }
        }

        return $labels;
    }

    public function add(CalendarDayKind $kind, string $from, string $until, string $label, ?string $colour, ?int $parish, int $account, ?int $printChannel = null): int|CalendarDayProblem
    {
        if (! in_array($kind->value, CalendarDayRules::KINDS, true)) {
            return CalendarDayProblem::InvalidKind;
        }
        if (! CalendarDayRules::scoped($kind->value, $parish, $printChannel)) {
            return CalendarDayProblem::InvalidChannel;
        }
        $days = CalendarDayRules::span($from, $until);
        if (is_string($days)) {
            return CalendarDayProblem::from($days);
        }
        $values = $this->values($label, $colour, $parish);
        if ($values instanceof CalendarDayProblem) {
            return $values;
        }

        return $this->db()->transaction(function () use ($kind, $days, $values, $account, $printChannel): int {
            $now = $this->clock->now();
            foreach ($days as $day) {
                $id = self::int($this->db()->table(self::TABLE)->insertGetId($values + [
                    'kind' => $kind->value,
                    'day' => $day,
                    'print_channel_id' => $printChannel,
                    'created_by' => $account,
                    'created_at' => $now,
                    'last_changed_by' => $account,
                    'last_changed_at' => $now,
                ]));
                $this->audit->record(self::action($kind->value, 'added'), 'calendar_day', $id, null, ['kind' => $kind->value, 'day' => $day, 'label' => $values['label'], 'colour' => $values['colour'], 'parish' => $values['parish_id']] + ($printChannel === null ? [] : ['print_channel' => $printChannel]));
            }

            return count($days);
        });
    }

    public function change(int $entry, string $label, ?string $colour, ?int $parish, int $account): ?CalendarDayProblem
    {
        $values = $this->values($label, $colour, $parish);
        if ($values instanceof CalendarDayProblem) {
            $this->row($entry);

            return $values;
        }

        return $this->db()->transaction(function () use ($entry, $values, $account): ?CalendarDayProblem {
            $row = $this->row($entry);
            $channel = is_numeric($row['print_channel_id'] ?? null) ? (int) $row['print_channel_id'] : null;
            if (! CalendarDayRules::scoped(self::text($row['kind']), $values['parish_id'], $channel)) {
                return CalendarDayProblem::InvalidChannel;
            }
            $before = ['label' => $row['label'], 'colour' => $row['colour'], 'parish' => $row['parish_id'] === null ? null : self::int($row['parish_id'])];
            $after = ['label' => $values['label'], 'colour' => $values['colour'], 'parish' => $values['parish_id']];
            if ($before !== $after) {
                $this->db()->table(self::TABLE)->where('id', $entry)->update($values + ['last_changed_by' => $account, 'last_changed_at' => $this->clock->now()]);
                $this->audit->record(self::action(self::text($row['kind']), 'changed'), 'calendar_day', $entry, $before, $after);
            }

            return null;
        });
    }

    public function remove(int $entry): void
    {
        $this->db()->transaction(function () use ($entry): void {
            $row = $this->row($entry);
            $this->db()->table(self::TABLE)->where('id', $entry)->delete();
            $this->audit->record(self::action(self::text($row['kind']), 'removed'), 'calendar_day', $entry, ['kind' => $row['kind'], 'day' => substr(self::text($row['day']), 0, 10), 'label' => $row['label']], null);
        });
    }

    /** The audit action of a change of an entry of the kind: a holiday or a print channel date. */
    private static function action(string $kind, string $change): string
    {
        return (in_array($kind, CalendarDayRules::PRINT_KINDS, true) ? 'print_dates.' : 'holidays.').$change;
    }

    /** @return array{label: string, colour: ?string, parish_id: ?int}|CalendarDayProblem */
    private function values(string $label, ?string $colour, ?int $parish): array|CalendarDayProblem
    {
        $label = CalendarDayRules::label($label);
        if ($label === null) {
            return CalendarDayProblem::InvalidLabel;
        }
        $colour = CalendarDayRules::colour($colour);
        if ($colour === false) {
            return CalendarDayProblem::InvalidColour;
        }
        if ($parish !== null && ! $this->db()->table('parishes')->where('id', $parish)->exists()) {
            return CalendarDayProblem::UnknownParish;
        }

        return ['label' => $label, 'colour' => $colour, 'parish_id' => $parish];
    }

    /** @return array<string, mixed> */
    private function row(int $entry): array
    {
        $row = $this->db()->table(self::TABLE)->where('id', $entry)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException("No calendar day entry {$entry}.");
        }

        /** @var array<string, mixed> */
        return get_object_vars($row);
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
