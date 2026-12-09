<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use App\Modules\Scheduling\Contracts\FactShape;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use LogicException;

/**
 * Answers a booking query with one statement on the bookings (ADR-0077 items 7, 9 and 11). The
 * condition tree becomes one WHERE clause; every part of it answers true or false and never
 * "unknown", so that "not" means what it says for a fact without a value. Values travel as bindings
 * only.
 *
 * @phpstan-type Sql array{string, list<int|string>}
 */
final readonly class BookingSearchTable implements BookingSearch
{
    private const string FORMAT = 'Y-m-d H:i:s';

    /** The position of a booking without a value in an ascending order by a ranking. */
    private const int LAST = 2147483647;

    /**
     * The facts kept in a column of the booking.
     *
     * @var array<string, string>
     */
    private const array COLUMNS = [
        'title' => 'b.title',
        'short_title' => 'b.short_title',
        'topic' => 'b.topic',
        'description' => 'b.description',
        'internal_remarks' => 'b.internal_remarks',
        'kind' => 'b.kind',
        'status' => 'b.status',
        'room_approval' => 'b.room_approval',
        'equipment_approval' => 'b.equipment_approval',
        'rental_status' => 'b.rental_status_id',
        'block_reason' => 'b.block_reason_id',
        'organizer' => 'b.organizer_person_id',
        'renter' => 'b.renter_person_id',
        'registration_person' => 'b.registration_person_id',
        'series' => 'b.series_id',
        'created_by' => 'b.created_by',
        'last_changed_by' => 'b.last_changed_by',
        'start' => 'b.starts_at',
        'end' => 'b.ends_at',
        'created_at' => 'b.created_at',
        'last_changed_at' => 'b.last_changed_at',
        'registration_deadline' => 'b.registration_deadline_at',
        'duration' => 'TIMESTAMPDIFF(MINUTE, b.starts_at, b.ends_at)',
        'contact_internal_only' => 'b.contact_internal_only',
        'notice_board' => 'b.publish_notice_board',
        'local_press' => 'b.publish_local_press',
        // The website publication state of PublicationRules::state() with the tenant's rule (ADR-0098 item 10).
        'web_publication' => "CASE WHEN b.publish_website = 0 OR b.kind = 'blocked_period' OR b.deleted_at IS NOT NULL OR b.status <=> 'cancelled' THEN 'not_flagged'"
            ." WHEN NOT EXISTS (SELECT 1 FROM booking_publication_areas pa WHERE pa.booking_id = b.id) THEN 'no_area'"
            ." WHEN b.room_approval = 'not_approved' AND COALESCE((SELECT s.value FROM settings s WHERE s.`key` = 'publishing.room_approval_required'), '1') <> '0' THEN 'approval_outstanding'"
            ." ELSE 'ready' END",
    ];

    /**
     * The facts kept in rows beside the booking: the rows of one booking, and the column of the value.
     *
     * @var array<string, array{string, string}>
     */
    private const array SETS = [
        'contributors' => ['booking_contributors x WHERE x.booking_id = b.id', 'x.person_id'],
        'role_holders' => ['booking_roles x WHERE x.booking_id = b.id AND x.person_id IS NOT NULL', 'x.person_id'],
        'roles' => ['booking_roles x WHERE x.booking_id = b.id', 'x.role_id'],
        'services' => ['booking_services x WHERE x.booking_id = b.id', 'x.service_id'],
        'service_responsibles' => ['booking_services x WHERE x.booking_id = b.id AND x.person_id IS NOT NULL', 'x.person_id'],
        'parishes' => ['booking_parishes x WHERE x.booking_id = b.id', 'x.parish_id'],
        'rooms' => ['booking_rooms x WHERE x.booking_id = b.id', 'x.room_id'],
        'buildings' => ['booking_rooms x JOIN rooms r ON r.id = x.room_id WHERE x.booking_id = b.id', 'r.building_id'],
        'room_groups' => ['booking_rooms x JOIN rooms r ON r.id = x.room_id WHERE x.booking_id = b.id AND r.room_group_id IS NOT NULL', 'r.room_group_id'],
        'equipment' => ['booking_equipment x WHERE x.booking_id = b.id', 'x.equipment_id'],
        'publication_areas' => ['booking_publication_areas x WHERE x.booking_id = b.id', 'x.publication_area_id'],
        'print_channels' => ['booking_print_channels x WHERE x.booking_id = b.id', 'x.print_channel_id'],
        'advertising_channels' => ['booking_advertising_channels x WHERE x.booking_id = b.id', 'x.advertising_channel_id'],
        'document_types' => ['booking_documents x WHERE x.booking_id = b.id', 'x.type'],
    ];

    /** An earlier booking of the same series that is not deleted: its absence makes a booking the first. */
    private const string EARLIER = 'EXISTS (SELECT 1 FROM bookings e WHERE e.series_id = b.series_id AND e.deleted_at IS NULL AND (e.starts_at < b.starts_at OR (e.starts_at = b.starts_at AND e.id < b.id)))';

    /** How a recorded conflict is bound to a booking: it belongs to both of its bookings. */
    private const string BOTH = '(x.booking_id = b.id OR x.other_booking_id = b.id)';

    /** The days a booking may occupy in a tally: ten years. */
    private const string DAYS = 'seq_0_to_3659';

    public function __construct(private DatabaseManager $databases, private Regional $regional, private Clock $clock, private BookingConflicts $trace) {}

    public function count(BookingQuery $query): int
    {
        if ($query->kinds === []) {
            return 0;
        }
        [$where, $bindings] = $this->where($query);
        $row = $this->db()->selectOne("SELECT COUNT(*) AS found FROM bookings b WHERE {$where}", $bindings);
        $found = is_object($row) ? ($row->found ?? null) : null;

        return is_numeric($found) ? (int) $found : 0;
    }

    public function page(BookingQuery $query, int $offset, int $limit): array
    {
        if ($query->kinds === [] || $limit < 1) {
            return [];
        }
        [$where, $bindings] = $this->where($query);
        $order = '';
        foreach ($query->order as $level) {
            [$sql, $values] = self::order($level);
            $order .= $sql;
            $bindings = [...$bindings, ...$values];
        }
        $rows = $this->db()->select(
            "SELECT b.id FROM bookings b WHERE {$where} ORDER BY {$order}b.starts_at, b.id LIMIT ? OFFSET ?",
            [...$bindings, $limit, max(0, $offset)],
        );
        $ids = [];
        foreach ($rows as $row) {
            $id = is_object($row) ? ($row->id ?? null) : null;
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    public function tally(BookingQuery $query, array $facts, ?int $qualifier = null, array $merged = []): array
    {
        if ($query->kinds === [] || $facts === []) {
            return [];
        }
        [$where, $bindings] = $this->where($query);
        [$start, $started] = $this->local('b.starts_at');
        // A booking that ends at midnight does not occupy the day that begins then.
        [$end, $ended] = $this->local('DATE_SUB(b.ends_at, INTERVAL 1 SECOND)');
        $inline = count($facts) === 1 ? $this->inline($facts[0]) : null;
        [$value, $valued] = $inline ?? ['t.v', []];
        if ($merged !== []) {
            // Stored values that count as one are named by it before the bookings are counted.
            $value = "CASE {$value}".str_repeat(' WHEN ? THEN ?', count($merged))." ELSE {$value} END";
            $pairs = [];
            foreach ($merged as $stored => $counted) {
                $pairs = [...$pairs, $stored, $counted];
            }
            $valued = [...$valued, ...$pairs, ...$valued];
        }
        $join = '';
        $joined = [];
        if ($inline === null) {
            [$source, $joined] = $this->source($facts, $qualifier, null);
            $join = "LEFT JOIN ({$source}) t ON t.bid = b.id ";
        }
        $rows = $this->db()->select(
            "SELECT {$value} AS tallied, COUNT(DISTINCT b.id) AS bookings, COUNT(DISTINCT DATE_ADD(DATE({$start}), INTERVAL s.seq DAY)) AS days "
            ."FROM bookings b {$join}JOIN ".self::DAYS." s ON s.seq <= GREATEST(0, DATEDIFF(DATE({$end}), DATE({$start}))) "
            ."WHERE {$where} GROUP BY tallied ORDER BY bookings DESC, tallied",
            [...$valued, ...$started, ...$joined, ...$ended, ...$started, ...$bindings],
        );
        $text = self::textual($facts);
        $tally = [];
        foreach ($rows as $row) {
            $value = is_object($row) ? ($row->tallied ?? null) : null;
            $found = is_object($row) ? ($row->bookings ?? 0) : 0;
            $days = is_object($row) ? ($row->days ?? 0) : 0;
            $tally[] = new BookingTally(self::value($value, $text), is_numeric($found) ? (int) $found : 0, is_numeric($days) ? (int) $days : 0);
        }

        return $tally;
    }

    public function values(array $bookings, array $facts, ?int $qualifier = null): array
    {
        if ($bookings === [] || $facts === []) {
            return [];
        }
        [$source, $bindings] = $this->source($facts, $qualifier, $bookings);
        $text = self::textual($facts);
        $values = [];
        foreach ($this->db()->select("SELECT t.bid, t.v FROM ({$source}) t ORDER BY t.bid, t.v", $bindings) as $row) {
            $booking = is_object($row) ? ($row->bid ?? null) : null;
            $value = self::value(is_object($row) ? ($row->v ?? null) : null, $text);
            if (is_numeric($booking) && $value !== null) {
                $values[(int) $booking][] = $value;
            }
        }

        return $values;
    }

    /** @param list<BookingFact> $facts */
    private static function textual(array $facts): bool
    {
        return array_filter($facts, static fn (BookingFact $fact): bool => in_array($fact->shape(), [FactShape::Text, FactShape::Instant], true)) !== [];
    }

    /** A value as the contract names it: a number as an integer unless the fact is a text. */
    private static function value(mixed $value, bool $text): int|string|null
    {
        return match (true) {
            ! $text && is_numeric($value) => (int) $value,
            is_string($value) || is_int($value) => $value,
            default => null,
        };
    }

    /**
     * One level of the order, ending with a comma (ADR-0080 items 3 and 4). A booking without a
     * value comes last in both directions: ascending by a flag or a large position in front,
     * descending because nothing and the position 0 are the smallest.
     *
     * @return Sql
     */
    private static function order(BookingOrder $level): array
    {
        $ranking = $level->ranking === null ? null : self::bindable($level->ranking);
        if ($ranking === []) {
            return ['', []];
        }
        if ($ranking === null) {
            $column = self::column($level->fact);

            return [$level->descending ? "{$column} DESC, " : "{$column} IS NULL, {$column}, ", []];
        }
        $marks = self::marks($ranking);
        if ($level->fact->shape() !== FactShape::Set) {
            $position = 'FIELD('.self::column($level->fact).", {$marks})";

            return [$level->descending ? "{$position} DESC, " : "COALESCE(NULLIF({$position}, 0), ".self::LAST.'), ', $ranking];
        }
        [$rows, $column] = self::rows($level->fact);
        $position = "NULLIF(FIELD({$column}, {$marks}), 0)";

        return [$level->descending
            ? "COALESCE((SELECT MIN({$position}) FROM {$rows}), 0) DESC, "
            : "COALESCE((SELECT MIN({$position}) FROM {$rows}), ".self::LAST.'), ', $ranking];
    }

    /** @return Sql */
    private function where(BookingQuery $query): array
    {
        $kinds = array_map(static fn (BookingKind $kind): string => $kind->value, $query->kinds);
        [$condition, $bindings] = $this->sql($query->condition);

        return ['b.deleted_at IS NULL AND b.kind IN ('.self::marks($kinds).") AND {$condition}", [...$kinds, ...$bindings]];
    }

    /** @return Sql */
    private function sql(BookingCondition $condition): array
    {
        if ($condition->fact !== null && $condition->test !== null) {
            return $this->test($condition->fact, $condition->test, self::bindable($condition->values), $condition->qualifier);
        }
        $parts = [];
        $bindings = [];
        foreach ($condition->parts as $part) {
            [$sql, $values] = $this->sql($part);
            $parts[] = $sql;
            $bindings = [...$bindings, ...$values];
        }

        return match (true) {
            $condition->type === BookingCondition::NOT => ['NOT '.$parts[0], $bindings],
            $parts === [] => [$condition->type === BookingCondition::ALL ? '1 = 1' : '1 = 0', []],
            default => ['('.implode($condition->type === BookingCondition::ALL ? ' AND ' : ' OR ', $parts).')', $bindings],
        };
    }

    /**
     * @param  list<int|string>  $values
     * @return Sql
     */
    private function test(BookingFact $fact, FactTest $test, array $values, ?int $qualifier): array
    {
        return match (true) {
            $fact === BookingFact::SeriesPosition => self::position($test, $values),
            $fact === BookingFact::Weekday => $this->weekday($test, $values),
            $fact === BookingFact::RoomConflicts => self::set($test, $values, ...self::conflicts(ResourceKind::Room)),
            $fact === BookingFact::EquipmentConflicts => self::set($test, $values, ...self::conflicts(ResourceKind::Equipment)),
            $fact === BookingFact::RoomConflictsResolved => self::set($test, $values, ...$this->resolved(ResourceKind::Room)),
            $fact === BookingFact::EquipmentConflictsResolved => self::set($test, $values, ...$this->resolved(ResourceKind::Equipment)),
            $fact->shape() === FactShape::Set => self::set($test, $values, ...[...self::rows($fact), $qualifier]),
            $fact->shape() === FactShape::Text => self::text(self::column($fact), $test, $values),
            default => self::scalar(self::column($fact), $test, $values),
        };
    }

    private static function column(BookingFact $fact): string
    {
        return self::COLUMNS[$fact->value] ?? throw new LogicException("The fact {$fact->value} has no column.");
    }

    /** @return array{string, string} */
    private static function rows(BookingFact $fact): array
    {
        return self::SETS[$fact->value] ?? throw new LogicException("The fact {$fact->value} has no rows.");
    }

    /**
     * A fact in a column or an expression of the booking.
     *
     * @param  list<int|string>  $values
     * @return Sql
     */
    private static function scalar(string $column, FactTest $test, array $values): array
    {
        return match ($test) {
            FactTest::IsEmpty => ["{$column} IS NULL", []],
            FactTest::Before => ["{$column} < ?", $values],
            FactTest::After => ["{$column} > ?", $values],
            FactTest::From => ["{$column} >= ?", $values],
            default => ["({$column} IS NOT NULL AND {$column} IN (".self::marks($values).'))', $values],
        };
    }

    /**
     * A text of the booking, compared without regard to case by the collation of the column.
     *
     * @param  list<int|string>  $values
     * @return Sql
     */
    private static function text(string $column, FactTest $test, array $values): array
    {
        $first = (string) ($values[0] ?? '');
        $like = strtr($first, ['!' => '!!', '%' => '!%', '_' => '!_']);

        return match ($test) {
            FactTest::IsEmpty => ["({$column} IS NULL OR {$column} = '')", []],
            FactTest::Contains => ["({$column} IS NOT NULL AND {$column} LIKE ? ESCAPE '!')", ["%{$like}%"]],
            FactTest::StartsWith => ["({$column} IS NOT NULL AND {$column} LIKE ? ESCAPE '!')", ["{$like}%"]],
            // A word begins where no letter and no digit stands before it.
            FactTest::WordPrefix => ["({$column} IS NOT NULL AND {$column} REGEXP ?)", ['(?i)(?<![\p{L}\p{N}])'.preg_quote($first)]],
            default => ["({$column} IS NOT NULL AND {$column} IN (".self::marks($values).'))', $values],
        };
    }

    /**
     * A fact kept in rows beside the booking.
     *
     * @param  list<int|string>  $values
     * @return Sql
     */
    private static function set(FactTest $test, array $values, string $rows, string $column, ?int $qualifier = null): array
    {
        $bindings = [];
        if ($qualifier !== null) {
            $rows .= ' AND x.role_id = ?';
            $bindings[] = $qualifier;
        }
        if ($test === FactTest::IsEmpty) {
            return ["NOT EXISTS (SELECT 1 FROM {$rows})", $bindings];
        }

        return ["EXISTS (SELECT 1 FROM {$rows} AND {$column} IN (".self::marks($values).'))', [...$bindings, ...$values]];
    }

    /** @return array{string, string} the open recorded conflicts of a booking on one kind of resource */
    private static function conflicts(ResourceKind $kind): array
    {
        return ['booking_conflicts x WHERE '.self::BOTH." AND x.resolved_at IS NULL AND x.resource_kind = '{$kind->value}'", 'x.type'];
    }

    /**
     * The recorded conflicts of a booking on one kind of resource that were resolved within the
     * tenant's period (ADR-0069 item 6); the moment is written by this class, never by a caller.
     *
     * @return array{string, string}
     */
    private function resolved(ResourceKind $kind): array
    {
        $since = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->modify("-{$this->trace->period()} days")->format(self::FORMAT);

        return ['booking_conflicts x WHERE '.self::BOTH." AND x.resolved_at >= '{$since}' AND x.resource_kind = '{$kind->value}'", 'x.type'];
    }

    /**
     * @param  list<int|string>  $values
     * @return Sql
     */
    private static function position(FactTest $test, array $values): array
    {
        if ($test === FactTest::IsEmpty) {
            return ['1 = 0', []];
        }
        $parts = [];
        foreach (array_unique($values) as $value) {
            $parts[] = match ($value) {
                'none' => 'b.series_id IS NULL',
                'first' => '(b.series_id IS NOT NULL AND NOT '.self::EARLIER.')',
                'member' => '(b.series_id IS NOT NULL AND '.self::EARLIER.')',
                default => '1 = 0',
            };
        }

        return ['('.implode(' OR ', $parts).')', []];
    }

    /**
     * The local weekday of the start (ADR-0077 item 9): the offset of the tenant's zone is chosen in
     * the statement by the transitions that fall into the span of the stored bookings.
     *
     * @param  list<int|string>  $values
     * @return Sql
     */
    private function weekday(FactTest $test, array $values): array
    {
        if ($test === FactTest::IsEmpty) {
            return ['1 = 0', []];
        }
        [$local, $bindings] = $this->local('b.starts_at');

        return ["WEEKDAY({$local}) + 1 IN (".self::marks($values).')', [...$bindings, ...$values]];
    }

    /**
     * An instant of the booking in the tenant's time zone (ADR-0077 item 9): the offset of the zone
     * is chosen in the statement by the transitions that fall into the span of the stored bookings.
     *
     * @return Sql
     */
    private function local(string $column): array
    {
        $span = $this->db()->selectOne('SELECT MIN(LEAST(starts_at, created_at)) AS first, MAX(GREATEST(ends_at, last_changed_at)) AS last FROM bookings');
        $first = is_object($span) && is_string($span->first ?? null) ? $span->first : '2000-01-01 00:00:00';
        $last = is_object($span) && is_string($span->last ?? null) ? $span->last : $first;
        $utc = new DateTimeZone('UTC');
        $transitions = (new DateTimeZone($this->regional->current()->timeZone))->getTransitions(
            (new DateTimeImmutable($first, $utc))->getTimestamp(),
            (new DateTimeImmutable($last, $utc))->getTimestamp(),
        );
        $offset = 'CASE';
        $bindings = [];
        $before = $transitions[0]['offset'] ?? 0;
        foreach (array_slice($transitions, 1) as $transition) {
            $offset .= " WHEN {$column} < ? THEN ?";
            $bindings[] = (new DateTimeImmutable('@'.$transition['ts']))->format(self::FORMAT);
            $bindings[] = $before;
            $before = $transition['offset'];
        }
        $offset = $bindings === [] ? '?' : "{$offset} ELSE ? END";
        $bindings[] = $before;

        return ["DATE_ADD({$column}, INTERVAL ({$offset}) SECOND)", $bindings];
    }

    /**
     * The value of a fact that a booking has at most one of, as an expression on the booking; null
     * for a fact kept in rows beside it.
     *
     * @return ?Sql
     */
    private function inline(BookingFact $fact): ?array
    {
        if ($fact === BookingFact::Weekday) {
            [$local, $bindings] = $this->local('b.starts_at');

            return ["WEEKDAY({$local}) + 1", $bindings];
        }
        if ($fact === BookingFact::SeriesPosition) {
            return ["CASE WHEN b.series_id IS NULL THEN 'none' WHEN ".self::EARLIER." THEN 'member' ELSE 'first' END", []];
        }
        if ($fact === BookingFact::Organizer) {
            // An internal contact is shown to some readers only, so it is no value here.
            return ['CASE WHEN b.contact_internal_only = 1 THEN NULL ELSE b.organizer_person_id END', []];
        }
        if (! isset(self::COLUMNS[$fact->value])) {
            return null;
        }
        $column = self::COLUMNS[$fact->value];
        if ($fact->shape() === FactShape::Instant) {
            [$local, $bindings] = $this->local($column);

            return ["DATE_FORMAT({$local}, '%Y-%m-%d')", $bindings];
        }

        return [$fact->shape() === FactShape::Text ? "NULLIF(TRIM({$column}), '')" : $column, []];
    }

    /**
     * The values of facts as rows of a booking and a value, without the empty ones.
     *
     * @param  list<BookingFact>  $facts
     * @param  ?list<int>  $bookings  the bookings asked for; null for all
     * @return Sql
     */
    private function source(array $facts, ?int $qualifier, ?array $bookings): array
    {
        $only = static fn (string $column): string => $bookings === null ? '1 = 1' : "{$column} IN (".self::marks($bookings).')';
        $selects = [];
        $bindings = [];
        foreach ($facts as $fact) {
            $inline = $this->inline($fact);
            if ($inline !== null) {
                $selects[] = "SELECT b.id AS bid, {$inline[0]} AS v FROM bookings b WHERE b.deleted_at IS NULL AND ".$only('b.id');
                $bindings = [...$bindings, ...$inline[1], ...$bookings ?? []];

                continue;
            }
            $conflicts = match ($fact) {
                BookingFact::RoomConflicts => self::conflicts(ResourceKind::Room),
                BookingFact::EquipmentConflicts => self::conflicts(ResourceKind::Equipment),
                default => null,
            };
            [$rows, $column] = $conflicts ?? self::rows($fact);
            // A conflict belongs to both of its bookings.
            foreach ($conflicts === null ? ['x.booking_id' => 'x.booking_id = b.id'] : ['x.booking_id' => self::BOTH, 'x.other_booking_id' => self::BOTH] as $booking => $bound) {
                $select = "SELECT {$booking} AS bid, {$column} AS v FROM ".str_replace($bound, $only($booking), $rows);
                $bindings = [...$bindings, ...$bookings ?? []];
                if ($qualifier !== null && $fact === BookingFact::RoleHolders) {
                    $select .= ' AND x.role_id = ?';
                    $bindings[] = $qualifier;
                }
                $selects[] = $select;
            }
        }

        return ['SELECT u.bid, u.v FROM ('.implode(' UNION ', $selects).') u WHERE u.v IS NOT NULL', $bindings];
    }

    /**
     * @param  list<int|string|bool>  $values
     * @return list<int|string>
     */
    private static function bindable(array $values): array
    {
        return array_map(static fn (int|string|bool $value): int|string => is_bool($value) ? (int) $value : $value, $values);
    }

    /** @param list<int|string> $values */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
