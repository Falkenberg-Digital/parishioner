<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Audit;

use App\Platform\Audit\AuditChannel;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditPage;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * The `audit_records` table of the current tenant (ADR-0035 item 2). The only code that names the
 * table: it inserts and never updates, and deletes only for the retention (items 4 and 6); an
 * architecture test keeps it that way.
 */
final readonly class AuditTable implements AuditTrail
{
    public const string TABLE = 'audit_records';

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditContext $context, private Auth $auth) {}

    public function record(string $action, string $subjectType, int|string|null $subjectId, ?array $before = null, ?array $after = null): void
    {
        $actor = $this->context->channel() === AuditChannel::Web ? $this->auth->guard('web')->id() : null;
        $this->db()->table(self::TABLE)->insert([
            'occurred_at' => $this->clock->now(),
            'action' => $action,
            'actor_account_id' => is_numeric($actor) ? (int) $actor : null,
            'actor_label' => $this->context->label(),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'before' => self::encode($before),
            'after' => self::encode($after),
            'channel' => $this->context->channel()->value,
            'address' => $this->context->address(),
        ]);
    }

    /**
     * Removes the records that occurred before the moment, for the retention task only (ADR-0035 item 6).
     *
     * @return int the number removed
     */
    public function expire(DateTimeImmutable $before): int
    {
        return $this->db()->table(self::TABLE)->where('occurred_at', '<', $before)->delete();
    }

    public function actions(): array
    {
        return array_values(array_filter(
            $this->db()->table(self::TABLE)->distinct()->orderBy('action')->pluck('action')->all(),
            is_string(...),
        ));
    }

    public function search(AuditFilter $filter, int $page, int $perPage): AuditPage
    {
        $query = $this->db()->table(self::TABLE)
            ->when($filter->actorAccount !== null, static fn (Builder $query): Builder => $query->where('actor_account_id', $filter->actorAccount))
            ->when($filter->action !== null, static fn (Builder $query): Builder => $query->where('action', $filter->action))
            ->when($filter->from !== null, static fn (Builder $query): Builder => $query->where('occurred_at', '>=', $filter->from))
            ->when($filter->until !== null, static fn (Builder $query): Builder => $query->where('occurred_at', '<', $filter->until));
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('occurred_at')->orderByDesc('id')
            ->offset(max(0, $page - 1) * $perPage)->limit($perPage)->get();
        $records = [];
        foreach ($rows as $row) {
            /** @var array<string, mixed> $fields */
            $fields = get_object_vars($row);
            $records[] = self::recordFrom($fields);
        }

        return new AuditPage($records, $total);
    }

    /** @param array<string, mixed> $row */
    private static function recordFrom(array $row): AuditRecord
    {
        return new AuditRecord(
            self::int($row['id'] ?? null) ?? 0,
            new DateTimeImmutable(self::text($row['occurred_at'] ?? null) ?? 'now', new DateTimeZone('UTC')),
            self::text($row['action'] ?? null) ?? '',
            self::int($row['actor_account_id'] ?? null),
            self::text($row['actor_label'] ?? null),
            self::text($row['subject_type'] ?? null) ?? '',
            self::text($row['subject_id'] ?? null),
            self::decode($row['before'] ?? null),
            self::decode($row['after'] ?? null),
            AuditChannel::tryFrom(self::text($row['channel'] ?? null) ?? '') ?? AuditChannel::Console,
            self::text($row['address'] ?? null),
        );
    }

    /** @param array<string, mixed>|null $values */
    private static function encode(?array $values): ?string
    {
        return $values === null ? null : json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed>|null */
    private static function decode(mixed $value): ?array
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;
        if (! is_array($decoded)) {
            return null;
        }
        $values = [];
        foreach ($decoded as $key => $item) {
            $values[(string) $key] = $item;
        }

        return $values;
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
