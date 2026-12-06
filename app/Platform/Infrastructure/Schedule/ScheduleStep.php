<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Schedule;

use App\Platform\Infrastructure\Queue\DrainStep;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Schedule\ScheduledTask;
use App\Platform\Tenancy\Tenant;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use Illuminate\Queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * The second step of every drain (ADR-0036 items 2 and 6): for each served tenant and task, reports
 * a missed window once and queues the task when it is due, once however many intervals were missed
 * (NFR-OPS-019 criteria 1 and 2).
 */
final readonly class ScheduleStep implements DrainStep
{
    public function __construct(
        private TenantRegistry $registry,
        private Tenancy $tenancy,
        private ScheduledTasks $tasks,
        private ScheduleRuns $runs,
        private QueueManager $queues,
        private Clock $clock,
        private LoggerInterface $log,
        private string $connection = 'database',
    ) {}

    public function run(): void
    {
        $tasks = $this->tasks->all();
        if ($tasks === []) {
            return;
        }
        foreach ($this->registry->all() as $tenant) {
            if (! $tenant->status->isServed()) {
                continue;
            }
            foreach ($tasks as $task) {
                $this->reportMiss($tenant, $task);
                $this->queueWhenDue($tenant, $task);
            }
        }
    }

    private function reportMiss(Tenant $tenant, ScheduledTask $task): void
    {
        $since = $this->runs->expectedSince($tenant->id, $task->name());
        $allowed = ($task->intervalMinutes() + $task->windowMinutes()) * 60;
        if ($since === null || ! $this->passed($since, $allowed)) {
            return;
        }
        $reported = $this->runs->lastMissReported($tenant->id, $task->name());
        if ($reported !== null && $reported >= $since && ! $this->passed($reported, $allowed)) {
            return;
        }
        $this->runs->missed($tenant->id, $task->name());
        $this->log->critical("The scheduled task {$task->name()} of the tenant {$tenant->key} has not succeeded within its window.", [
            'tenant' => $tenant->id,
            'task' => $task->name(),
            'since' => $since->format(DATE_ATOM),
        ]);
    }

    private function queueWhenDue(Tenant $tenant, ScheduledTask $task): void
    {
        $last = $this->runs->lastQueued($tenant->id, $task->name());
        if ($last !== null && ! $this->passed($last, $task->intervalMinutes() * 60)) {
            return;
        }
        $run = $this->runs->queued($tenant->id, $task->name());
        $this->tenancy->run($tenant, function () use ($run, $task): void {
            $this->queues->connection($this->connection)->push(new RunScheduledTask($run, $task->name()));
        });
    }

    private function passed(DateTimeImmutable $since, int $seconds): bool
    {
        return $this->clock->now()->getTimestamp() - $since->getTimestamp() >= $seconds;
    }
}
