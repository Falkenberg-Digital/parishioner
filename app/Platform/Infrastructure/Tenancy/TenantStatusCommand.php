<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Tenancy\TenantStatus;
use App\Platform\Time\Clock;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * `php artisan platform:tenant-status <key> <active|suspended|closed> --operator=…`: moves a tenant
 * through its lifecycle (FR-ADM-001) and records the change with the operator and the time
 * (NFR-OPS-020). The new status applies to the tenant's next request and job, and suspending or
 * closing a tenant ends every one of its sessions (FR-ADM-002).
 */
final class TenantStatusCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:tenant-status
        {key : The tenant key}
        {status : active, suspended or closed}
        {--operator= : Who changes the status, for the operation record}';

    /** @var string */
    protected $description = 'Activate, suspend or close a tenant (FR-ADM-001)';

    public function handle(TenantRegistry $registry, OperationLog $operations, Clock $clock, Tenancy $tenancy, DatabaseManager $databases): int
    {
        $key = $this->argument('key');
        $operator = $this->option('operator');
        $operator = is_string($operator) ? trim($operator) : '';
        $requested = $this->argument('status');
        $status = TenantStatus::tryFrom($requested);
        $tenant = $registry->findByKey($key);

        if ($operator === '') {
            $this->error('--operator is required.');

            return self::FAILURE;
        }
        if ($status === null) {
            $this->error('The status is one of active, suspended and closed.');

            return self::FAILURE;
        }
        if ($tenant === null) {
            $this->error('No tenant is registered under that key.');

            return self::FAILURE;
        }

        $action = "tenant.status.{$status->value}";
        try {
            $registry->changeStatus($tenant, $status, $clock->now());
        } catch (InvalidArgumentException $refused) {
            $operations->record($tenant, $operator, $action, OperationLog::FAILED);
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        if (! $status->isServed()) {
            // Every session of the tenant ends now, not only while the tenant is refused (FR-ADM-002 criterion 1).
            $tenancy->run($tenant, static fn (): int => $databases->connection()->table('sessions')->delete());
        }
        $operations->record($tenant, $operator, $action, OperationLog::SUCCEEDED);
        $this->line("{$tenant->key}: {$tenant->status->value} -> {$status->value}");

        return self::SUCCESS;
    }
}
