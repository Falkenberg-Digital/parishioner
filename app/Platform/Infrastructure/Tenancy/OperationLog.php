<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Tenancy\Tenant;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;

/**
 * Records every operator action that affects a tenant with the operator, the tenant, the action,
 * the time and the outcome (NFR-OPS-020). Rows are only ever added.
 */
final readonly class OperationLog
{
    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    public function __construct(private ConnectionInterface $central, private Clock $clock) {}

    public function record(?Tenant $tenant, string $operator, string $action, string $outcome): void
    {
        $this->central->table('platform_operations')->insert([
            'tenant_id' => $tenant?->id,
            'operator' => mb_substr($operator, 0, 100),
            'action' => $action,
            'outcome' => $outcome,
            'occurred_at' => $this->clock->now(),
        ]);
    }

    /** @return list<array{operator: string, action: string, outcome: string, occurred_at: string}> the records of one tenant, oldest first */
    public function forTenant(Tenant $tenant): array
    {
        $rows = [];
        foreach ($this->central->table('platform_operations')->where('tenant_id', $tenant->id)->orderBy('id')->get() as $row) {
            $text = static fn (string $name): string => isset($row->{$name}) && is_scalar($row->{$name}) ? (string) $row->{$name} : '';
            $rows[] = ['operator' => $text('operator'), 'action' => $text('action'), 'outcome' => $text('outcome'), 'occurred_at' => $text('occurred_at')];
        }

        return $rows;
    }
}
