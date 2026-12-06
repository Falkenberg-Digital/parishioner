<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\RunsWithoutTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Platform work of the isolation tests: runs without a tenant and notes that none was set. */
final class RecordPlatformWork implements RunsWithoutTenant, ShouldQueue
{
    use Queueable;

    /** @var list<bool> */
    public static array $ranWithoutTenant = [];

    public function handle(CurrentTenant $current): void
    {
        self::$ranWithoutTenant[] = $current->find() === null;
    }
}
