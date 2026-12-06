<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Platform\Tenancy\RunsWithoutTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A job that sets its own delay between attempts. */
final class WaitsItsOwnTime implements RunsWithoutTenant, ShouldQueue
{
    use Queueable;

    public int $backoff = 10;

    public function handle(): void {}
}
