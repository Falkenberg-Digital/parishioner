<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Outbox;

use App\Platform\Infrastructure\Queue\DrainStep;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Queue\QueueManager;
use Throwable;

/**
 * The first step of every drain (ADR-0036 items 2 and 4): moves each served tenant's unrelayed
 * messages into the tenant's queue. A tenant whose database fails is reported and skipped, so it
 * holds up no other tenant.
 */
final readonly class OutboxRelay implements DrainStep
{
    public function __construct(
        private TenantRegistry $registry,
        private Tenancy $tenancy,
        private OutboxTable $outbox,
        private QueueManager $queues,
        private ExceptionHandler $errors,
        private string $connection = 'database',
    ) {}

    public function run(): void
    {
        foreach ($this->registry->all() as $tenant) {
            if (! $tenant->status->isServed()) {
                continue;
            }
            try {
                $this->tenancy->run($tenant, fn (): int => $this->outbox->relay(
                    function (DeliverMessage $message): void {
                        $this->queues->connection($this->connection)->push($message);
                    },
                ));
            } catch (Throwable $error) {
                $this->errors->report($error);
            }
        }
    }
}
