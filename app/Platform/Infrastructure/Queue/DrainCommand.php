<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use Illuminate\Console\Command;

/**
 * `php artisan platform:drain`: runs the drain once (ADR-0020 item 3, ADR-0036). With `--address`
 * it prints the path for the hosting's task planner instead.
 */
final class DrainCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:drain
        {--budget=25 : Seconds the drain may work}
        {--address : Print the drain address for the task planner and do nothing else}';

    /** @var string */
    protected $description = 'Relay the outboxes, queue due tasks and work queued jobs, fairly across tenants (ADR-0036)';

    public function handle(Drain $drain, DrainAddress $address): int
    {
        if ($this->option('address') === true) {
            $this->line($address->path());

            return self::SUCCESS;
        }
        $budget = $this->option('budget');
        $outcome = $drain->run(is_numeric($budget) && (int) $budget > 0 ? (int) $budget : Drain::BUDGET_SECONDS);
        $this->line($outcome->ran ? "Drained: {$outcome->jobs} job(s) taken." : 'Another drain is running; nothing done.');

        return self::SUCCESS;
    }
}
