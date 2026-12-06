<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\ConflictRecord;
use App\Modules\Scheduling\Contracts\ConflictResolution;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Domain\ConflictTraceRules;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * Keeps the conflict records in step with the bookings (FR-BKG-035, ADR-0069): every save opens a
 * record for each new obstacle of the booking and resolves the open records whose obstacle is gone,
 * in the transaction of the save, and reports both to the two bookings as change events
 * (FR-BKG-034).
 *
 * @phpstan-import-type Pair from ConflictTraceRules
 */
final readonly class ConflictTrace implements BookingConflicts
{
    public const string PERIOD = 'scheduling.conflicts.period_days';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private Availability $availability,
        private SlotTable $slots,
        private ChangeEvents $events,
        private TenantSettings $settings,
    ) {}

    /**
     * Follows one committed change of a booking, inside its transaction.
     *
     * @param  Booking  $booking  the booking as it stands after the change
     * @param  bool  $cancelled  the change cancelled the event or rental
     * @param  list<string>  $changed  the fields the change touched: start, end, rooms, equipment
     */
    public function follow(Booking $booking, bool $cancelled, array $changed, int $account): void
    {
        $deleted = $booking->deletedAt !== null;
        $current = $deleted ? [] : $this->pairs($booking);
        $open = $this->open($booking->id);
        $step = ConflictTraceRules::step(array_keys($open), array_keys($current));
        if ($step['opened'] === [] && $step['resolved'] === []) {
            return;
        }
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
        /** @var array<int, array{list<int>, list<int>}> $touched the opened and the resolved records by booking */
        $touched = [];
        foreach ($step['opened'] as $key) {
            $id = $this->insert($key, $current[$key], $booking, $now, $account);
            if ($id !== null) {
                $touched[$current[$key]['booking']][0][] = $id;
                $touched[$current[$key]['other']][0][] = $id;
            }
        }
        foreach ($step['resolved'] as $key) {
            $record = $open[$key];
            $resource = $record->resourceOf($booking->id);
            $resolution = ConflictTraceRules::resolution(
                $deleted,
                $booking->kind === BookingKind::BlockedPeriod,
                $cancelled,
                in_array($resource, $record->kind === ResourceKind::Room ? $booking->rooms : $booking->equipment, true),
                $changed,
            );
            $resolved = $this->db()->table('booking_conflicts')->where('id', $record->id)->whereNotNull('open_key')->update([
                'open_key' => null,
                'resolved_at' => $now,
                'resolved_by' => $account,
                'resolved_through' => $booking->id,
                'resolution' => $resolution,
            ]);
            if ($resolved === 1) {
                $touched[$record->booking][1][] = $record->id;
                $touched[$record->other][1][] = $record->id;
            }
        }
        ksort($touched);
        foreach ($touched as $id => $records) {
            // A deleted booking reports its deletion; its resolved conflicts are reported to the other bookings.
            if ($deleted && $id === $booking->id) {
                continue;
            }
            $after = array_map(static fn (ConflictRecord $record): int => $record->id, array_values($this->open($id)));
            $before = array_values(array_unique([...array_diff($after, $records[0] ?? []), ...($records[1] ?? [])]));
            sort($before);
            sort($after);
            $this->events->record($id, BookingChangeKind::Conflict, ['conflicts' => [$before, $after]], $account);
        }
    }

    /**
     * Links a granted approval to the resolved conflicts of the booking on resources of its group
     * that no earlier approval of the booking refers to (ADR-0069 item 5).
     *
     * @return list<int> the records linked
     */
    public function refer(int $approval, int $booking, ResourceKind $kind): array
    {
        $linked = $this->db()->table('booking_approval_conflicts')
            ->join('booking_approvals', 'booking_approvals.id', '=', 'booking_approval_conflicts.approval_id')
            ->where('booking_approvals.booking_id', $booking)
            ->pluck('booking_approval_conflicts.conflict_id')
            ->all();
        $ids = $this->db()->table('booking_conflicts')
            ->whereNotNull('resolved_at')
            ->where('resource_kind', $kind->value)
            ->where(static fn (Builder $query): Builder => $query->where('booking_id', $booking)->orWhere('other_booking_id', $booking))
            ->whereNotIn('id', $linked)
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $ids = array_values(array_map(self::int(...), $ids));
        $this->db()->table('booking_approval_conflicts')->insert(array_map(static fn (int $id): array => ['approval_id' => $approval, 'conflict_id' => $id], $ids));

        return $ids;
    }

    /**
     * The resolved conflicts each approval of a booking refers to.
     *
     * @return array<int, list<int>> by approval
     */
    public function referred(int $booking): array
    {
        $rows = $this->db()->table('booking_approval_conflicts')
            ->join('booking_approvals', 'booking_approvals.id', '=', 'booking_approval_conflicts.approval_id')
            ->where('booking_approvals.booking_id', $booking)
            ->orderBy('booking_approval_conflicts.conflict_id')
            ->get(['booking_approval_conflicts.approval_id', 'booking_approval_conflicts.conflict_id'])
            ->all();
        $referred = [];
        foreach ($rows as $row) {
            $referred[self::int($row->approval_id ?? null)][] = self::int($row->conflict_id ?? null);
        }

        return $referred;
    }

    public function of(int $booking): array
    {
        $rows = $this->db()->table('booking_conflicts')
            ->where(static fn (Builder $query): Builder => $query->where('booking_id', $booking)->orWhere('other_booking_id', $booking))
            ->orderByRaw('resolved_at is not null')
            ->orderByDesc('detected_at')
            ->orderByDesc('id')
            ->get()
            ->all();

        return array_values(array_map(self::record(...), $rows));
    }

    public function records(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db()->table('booking_conflicts')->whereIn('id', $ids)->orderBy('id')->get()->all();

        return array_values(array_map(self::record(...), $rows));
    }

    public function states(): array
    {
        $since = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->modify("-{$this->period()} days")->format(self::FORMAT);
        $rows = $this->db()->table('booking_conflicts')
            ->where(static fn (Builder $query): Builder => $query->whereNull('resolved_at')->orWhere('resolved_at', '>=', $since))
            ->orderBy('id')
            ->get(['booking_id', 'other_booking_id', 'resource_kind', 'resolved_at'])
            ->all();
        $resolved = [];
        foreach ($rows as $row) {
            $group = ($row->resource_kind ?? null) === ResourceKind::Room->value ? 'rooms' : 'equipment';
            foreach ([self::int($row->booking_id ?? null), self::int($row->other_booking_id ?? null)] as $booking) {
                $resolved[$booking][$group][] = ($row->resolved_at ?? null) !== null;
            }
        }

        return array_map(static fn (array $groups): array => [
            'rooms' => ConflictTraceRules::states($groups['rooms'] ?? []),
            'equipment' => ConflictTraceRules::states($groups['equipment'] ?? []),
        ], $resolved);
    }

    public function period(): int
    {
        return ConflictTraceRules::period($this->settings->get(self::PERIOD));
    }

    public function setPeriod(int $days): bool
    {
        if (! ConflictTraceRules::validPeriod($days)) {
            return false;
        }
        $this->settings->put(self::PERIOD, (string) $days);

        return true;
    }

    /**
     * The conflicts of the booking as it stands, by key.
     *
     * @return array<string, Pair>
     */
    private function pairs(Booking $booking): array
    {
        $obstacles = $this->availability->of($booking);
        $couplings = $obstacles === [] ? [] : $this->slots->couplings($booking->rooms);
        $pairs = [];
        foreach ($obstacles as $obstacle) {
            $pair = ConflictTraceRules::pair(
                $obstacle->type->value,
                $obstacle->kind->value,
                $booking->id,
                $obstacle->resource,
                $obstacle->booking,
                ConflictTraceRules::partner($obstacle->coupling, $obstacle->resource, $couplings),
            );
            $pairs[ConflictTraceRules::key($pair)] = $pair;
        }

        return $pairs;
    }

    /**
     * The open records of a booking by key, locked until the transaction ends.
     *
     * @return array<string, ConflictRecord>
     */
    private function open(int $booking): array
    {
        $rows = $this->db()->table('booking_conflicts')
            ->whereNotNull('open_key')
            ->where(static fn (Builder $query): Builder => $query->where('booking_id', $booking)->orWhere('other_booking_id', $booking))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->all();
        $open = [];
        foreach ($rows as $row) {
            $open[is_string($row->open_key ?? null) ? $row->open_key : ''] = self::record($row);
        }

        return $open;
    }

    /**
     * Opens one record; null when a save of the other booking opened it at the same moment.
     *
     * @param  Pair  $pair
     */
    private function insert(string $key, array $pair, Booking $saved, string $now, int $account): ?int
    {
        $other = $pair['booking'] === $saved->id ? $pair['other'] : $pair['booking'];
        $row = $this->db()->table('bookings')->where('id', $other)->first(['starts_at', 'ends_at']);
        if ($row === null) {
            return null;
        }
        [$from, $until] = ConflictTraceRules::span($saved->startsAt, $saved->endsAt, self::instant($row->starts_at ?? null), self::instant($row->ends_at ?? null));
        $inserted = $this->db()->table('booking_conflicts')->insertOrIgnore([
            'open_key' => $key,
            'type' => $pair['type'],
            'resource_kind' => $pair['kind'],
            'booking_id' => $pair['booking'],
            'other_booking_id' => $pair['other'],
            'resource_id' => $pair['resource'],
            'other_resource_id' => $pair['otherResource'],
            'starts_at' => $from->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            'ends_at' => $until->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            'detected_at' => $now,
            'detected_by' => $account,
        ]);

        return $inserted === 1 ? self::int($this->db()->table('booking_conflicts')->where('open_key', $key)->value('id')) : null;
    }

    private static function record(object $row): ConflictRecord
    {
        $fields = get_object_vars($row);

        return new ConflictRecord(
            self::int($fields['id'] ?? null),
            ObstacleType::from(is_string($fields['type'] ?? null) ? $fields['type'] : ''),
            ResourceKind::from(is_string($fields['resource_kind'] ?? null) ? $fields['resource_kind'] : ''),
            self::int($fields['booking_id'] ?? null),
            self::int($fields['other_booking_id'] ?? null),
            self::int($fields['resource_id'] ?? null),
            self::int($fields['other_resource_id'] ?? null),
            self::instant($fields['starts_at'] ?? null),
            self::instant($fields['ends_at'] ?? null),
            self::instant($fields['detected_at'] ?? null),
            self::int($fields['detected_by'] ?? null),
            ($fields['resolved_at'] ?? null) === null ? null : self::instant($fields['resolved_at']),
            ($fields['resolved_by'] ?? null) === null ? null : self::int($fields['resolved_by']),
            ($fields['resolved_through'] ?? null) === null ? null : self::int($fields['resolved_through']),
            ConflictResolution::tryFrom(is_string($fields['resolution'] ?? null) ? $fields['resolution'] : ''),
        );
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::FORMAT, is_string($value) ? $value : '', new DateTimeZone('UTC'));

        return $instant === false ? throw new InvalidArgumentException('A stored time is not readable.') : $instant;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
