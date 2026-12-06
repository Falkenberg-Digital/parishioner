<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Date;

/**
 * The one routine of ADR-0020 that does background work, built as ADR-0036 items 2 and 3 describe:
 * under a lock that only one drain holds, it runs the steps before the jobs (relaying the outboxes,
 * queuing due tasks), then takes one job from each tenant's interactive queue in turn, and bulk work
 * with at most a third of the budget while interactive work waits, until no job is left or the
 * budget is spent.
 */
final class Drain
{
    public const string LOCK = 'platform-drain';

    public const int BUDGET_SECONDS = 25;

    public const int TRIES = 5;

    /** Growing delays between attempts, in seconds: 1, 5, 15 and 60 minutes; written into each job's payload. */
    public const string BACKOFF = '60,300,900,3600';

    /** @var list<DrainStep> */
    private array $steps = [];

    public function __construct(
        private readonly ConnectionInterface $central,
        private readonly Worker $worker,
        private readonly Clock $clock,
        private readonly string $connection = 'database',
        private readonly string $table = 'jobs',
        private readonly int $retryAfter = 90,
        private readonly ?AuditContext $audit = null,
    ) {}

    /** A step that runs before the jobs at every drain, such as the outbox relay. */
    public function before(DrainStep $step): void
    {
        $this->steps[] = $step;
    }

    public function run(int $budgetSeconds = self::BUDGET_SECONDS): DrainOutcome
    {
        $lock = $this->central->selectOne('SELECT GET_LOCK(?, 0) AS held', [self::LOCK]);
        if (! is_object($lock) || ! is_numeric($lock->held ?? null) || (int) $lock->held !== 1) {
            return new DrainOutcome(false, 0);
        }
        try {
            // What the drain does is recorded as background work, also after a web response (ADR-0035 item 1).
            $this->audit?->drain();
            foreach ($this->steps as $step) {
                $step->run();
            }

            return new DrainOutcome(true, $this->work($budgetSeconds));
        } finally {
            $this->central->select('SELECT RELEASE_LOCK(?)', [self::LOCK]);
        }
    }

    private function work(int $budgetSeconds): int
    {
        $start = $this->clock->now()->getTimestamp();
        $options = new WorkerOptions(name: 'drain', sleep: 0, maxTries: self::TRIES);
        $jobs = 0;
        $bulkSeconds = 0;
        $seen = null;
        // A round that finds the same oldest jobs as the last one took nothing: stop rather than spin.
        while (($queues = $this->queuesWithWork()) !== [] && $queues !== $seen) {
            $seen = $queues;
            $queues = array_keys($queues);
            $interactive = array_values(array_filter($queues, static fn (string $queue): bool => ! TenantDatabaseQueue::isBulk($queue)));
            $bulk = array_values(array_diff($queues, $interactive));
            foreach ($interactive as $queue) {
                if ($this->spent($start, $budgetSeconds)) {
                    return $jobs;
                }
                $this->worker->runNextJob($this->connection, $queue, $options);
                $jobs++;
            }
            // Bulk work takes at most a third of the budget while interactive work waits (NFR-OPS-006 criterion 3).
            if ($interactive !== [] && $bulkSeconds * 3 >= $budgetSeconds) {
                continue;
            }
            foreach ($bulk as $queue) {
                if ($this->spent($start, $budgetSeconds)) {
                    return $jobs;
                }
                $before = $this->clock->now()->getTimestamp();
                $this->worker->runNextJob($this->connection, $queue, $options);
                $bulkSeconds += $this->clock->now()->getTimestamp() - $before;
                $jobs++;
            }
        }

        return $jobs;
    }

    private function spent(int $start, int $budgetSeconds): bool
    {
        return $this->clock->now()->getTimestamp() - $start >= $budgetSeconds;
    }

    /**
     * The queues that hold a job available now, with their oldest job, the oldest first.
     *
     * @return array<string, int>
     */
    private function queuesWithWork(): array
    {
        // The queue's own clock decides when a job is available, as it does when the job is taken.
        $now = Date::now()->getTimestamp();
        $expired = $now - $this->retryAfter;
        $rows = $this->central->table($this->table)
            ->selectRaw('queue, MIN(id) AS oldest')
            ->where('available_at', '<=', $now)
            ->where(static fn (Builder $query): Builder => $query->whereNull('reserved_at')->orWhere('reserved_at', '<=', $expired))
            ->groupBy('queue')
            ->orderBy('oldest')
            ->get();
        $queues = [];
        foreach ($rows as $row) {
            $fields = get_object_vars($row);
            if (is_string($fields['queue'] ?? null) && is_numeric($fields['oldest'] ?? null)) {
                $queues[$fields['queue']] = (int) $fields['oldest'];
            }
        }

        return $queues;
    }
}
