<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Schedule;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;
use UnexpectedValueException;

/** One run of a scheduled task for the tenant that queued it, recorded from start to outcome (ADR-0036 item 6). */
final class RunScheduledTask implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $run, public readonly string $task) {}

    public function handle(ScheduledTasks $tasks, ScheduleRuns $runs): void
    {
        $runs->started($this->run);
        try {
            $task = $tasks->find($this->task) ?? throw new UnexpectedValueException("No scheduled task is named {$this->task}.");
            $task->run();
        } catch (Throwable $error) {
            $runs->finished($this->run, $error);

            throw $error;
        }
        $runs->finished($this->run);
    }
}
