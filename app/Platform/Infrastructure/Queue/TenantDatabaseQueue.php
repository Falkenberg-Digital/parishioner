<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use App\Platform\Tenancy\CurrentTenant;
use Illuminate\Database\Connection;
use Illuminate\Queue\DatabaseQueue;

/**
 * Laravel's database queue with a queue per tenant and kind (ADR-0036 item 1): a job queued without
 * a queue name goes to `t<id>` of the current tenant, one queued on `bulk` to `t<id>-bulk`, and
 * either goes to `platform` when no tenant is set. A named queue stays as it is.
 */
final class TenantDatabaseQueue extends DatabaseQueue
{
    public const string BULK = 'bulk';

    public const string PLATFORM = 'platform';

    public function __construct(private readonly CurrentTenant $tenant, Connection $database, string $table, string $default = 'default', int $retryAfter = 60, bool $dispatchAfterCommit = false)
    {
        parent::__construct($database, $table, $default, $retryAfter, $dispatchAfterCommit);
    }

    /** The queue of the current tenant for interactive or bulk work. */
    public static function nameFor(?int $tenant, bool $bulk = false): string
    {
        if ($tenant === null) {
            return self::PLATFORM;
        }

        return $bulk ? "t{$tenant}-bulk" : "t{$tenant}";
    }

    public static function isBulk(string $queue): bool
    {
        return str_ends_with($queue, '-bulk');
    }

    /**
     * @param  string  $queue
     * @return string
     */
    protected function resolveQueue($queue)
    {
        $queue = parent::resolveQueue($queue);
        if ($queue === $this->default || $queue === self::BULK) {
            return self::nameFor($this->tenant->find()?->id, $queue === self::BULK);
        }

        return $queue;
    }
}
