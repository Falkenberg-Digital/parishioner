<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use App\Platform\Tenancy\CurrentTenant;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Queue\Connectors\ConnectorInterface;
use InvalidArgumentException;

/** Builds the `database` queue as a queue per tenant (ADR-0036 item 1). */
final readonly class TenantQueueConnector implements ConnectorInterface
{
    public function __construct(private ConnectionResolverInterface $connections, private CurrentTenant $tenant) {}

    /** @param array<mixed> $config */
    public function connect(array $config): TenantDatabaseQueue
    {
        $connection = $this->connections->connection(is_string($config['connection'] ?? null) ? $config['connection'] : null);
        if (! $connection instanceof Connection) {
            throw new InvalidArgumentException('The queue needs a database connection.');
        }

        return new TenantDatabaseQueue(
            $this->tenant,
            $connection,
            is_string($config['table'] ?? null) ? $config['table'] : 'jobs',
            is_string($config['queue'] ?? null) ? $config['queue'] : 'default',
            is_int($config['retry_after'] ?? null) ? $config['retry_after'] : 60,
            ($config['after_commit'] ?? false) === true,
        );
    }
}
