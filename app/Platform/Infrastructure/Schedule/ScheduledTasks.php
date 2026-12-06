<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Schedule;

use App\Platform\Schedule\ScheduledTask;

/** The scheduled tasks registered with the tag `TAG` (ADR-0036 item 6). */
final readonly class ScheduledTasks
{
    public const string TAG = 'platform.scheduled-tasks';

    /** @var array<string, ScheduledTask> */
    private array $tasks;

    /** @param iterable<mixed> $tasks the services tagged `TAG`; anything that is no task is left out */
    public function __construct(iterable $tasks)
    {
        $byName = [];
        foreach ($tasks as $task) {
            if ($task instanceof ScheduledTask) {
                $byName[$task->name()] = $task;
            }
        }
        $this->tasks = $byName;
    }

    /** @return list<ScheduledTask> */
    public function all(): array
    {
        return array_values($this->tasks);
    }

    public function find(string $name): ?ScheduledTask
    {
        return $this->tasks[$name] ?? null;
    }
}
