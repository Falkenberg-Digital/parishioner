<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Schedule;

use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Throwable;

/**
 * The central table `platform_schedule_runs` (ADR-0036 item 6, NFR-OPS-019 criterion 3): a row per
 * run of a task for a tenant, from queued to its outcome, and a row per reported miss.
 */
final readonly class ScheduleRuns
{
    public const string TABLE = 'platform_schedule_runs';

    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    public const string MISSED = 'missed';

    public function __construct(private ConnectionInterface $central, private Clock $clock) {}

    /** When the last run was queued; null when the task never ran for the tenant. */
    public function lastQueued(int $tenant, string $task): ?DateTimeImmutable
    {
        return self::time($this->runs($tenant, $task)->where('outcome', '<>', self::MISSED)->max('queued_at'));
    }

    /** Since when the task is expected to succeed: its last success, else its first run. */
    public function expectedSince(int $tenant, string $task): ?DateTimeImmutable
    {
        return self::time($this->runs($tenant, $task)->where('outcome', self::SUCCEEDED)->max('started_at'))
            ?? self::time($this->runs($tenant, $task)->where('outcome', '<>', self::MISSED)->min('queued_at'));
    }

    public function lastMissReported(int $tenant, string $task): ?DateTimeImmutable
    {
        return self::time($this->runs($tenant, $task)->where('outcome', self::MISSED)->max('queued_at'));
    }

    public function queued(int $tenant, string $task): int
    {
        return $this->central->table(self::TABLE)->insertGetId([
            'tenant_id' => $tenant,
            'task' => $task,
            'queued_at' => $this->clock->now(),
            'outcome' => self::QUEUED,
        ]);
    }

    public function missed(int $tenant, string $task): void
    {
        $this->central->table(self::TABLE)->insert([
            'tenant_id' => $tenant,
            'task' => $task,
            'queued_at' => $this->clock->now(),
            'outcome' => self::MISSED,
        ]);
    }

    public function started(int $run): void
    {
        $this->central->table(self::TABLE)->where('id', $run)->update([
            'started_at' => $this->clock->now(),
            'finished_at' => null,
            'outcome' => self::RUNNING,
            'error' => null,
        ]);
    }

    public function finished(int $run, ?Throwable $error = null): void
    {
        $this->central->table(self::TABLE)->where('id', $run)->update([
            'finished_at' => $this->clock->now(),
            'outcome' => $error === null ? self::SUCCEEDED : self::FAILED,
            'error' => $error === null ? null : mb_substr($error::class.': '.$error->getMessage(), 0, 1000),
        ]);
    }

    private function runs(int $tenant, string $task): Builder
    {
        return $this->central->table(self::TABLE)->where('tenant_id', $tenant)->where('task', $task);
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }
}
