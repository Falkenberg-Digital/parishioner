<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\JobTenant;
use App\Platform\Tenancy\NoTenantContext;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantNotServed;
use Illuminate\Queue\Events\JobProcessing;

/**
 * Carries the tenant into queued jobs (ADR-0031 item 7): the payload names the tenant that queued
 * the job, and the job runs with that tenant set. A job without a tenant fails before it runs unless
 * it is platform work (NFR-TEN-003 criterion 2); a job of a suspended tenant fails too (FR-ADM-002).
 * After the job, the tenant that was set before is set again. PlatformServiceProvider hooks it
 * into the queue.
 */
final class TenantJobs
{
    /** @var list<?Tenant> */
    private array $previous = [];

    public function __construct(
        public readonly CurrentTenant $current,
        private readonly Tenancy $tenancy,
        private readonly TenantRegistry $registry,
    ) {}

    public function starting(JobProcessing $event): void
    {
        $this->previous[] = $this->current->find();
        try {
            $id = JobTenant::required($event->job->payload());
            $tenant = $id === null ? null : $this->registry->find($id);
            if ($id !== null && ($tenant === null || ! $tenant->status->isServed())) {
                throw TenantNotServed::because($id, $tenant?->status);
            }
        } catch (NoTenantContext|TenantNotServed $refused) {
            // A retry cannot help: the job becomes a dead letter at once (ADR-0036 item 3).
            $event->job->fail($refused);

            throw $refused;
        }
        $this->tenancy->set($tenant);
    }

    public function finished(): void
    {
        if ($this->previous !== []) {
            $this->tenancy->set(array_pop($this->previous));
        }
    }
}
