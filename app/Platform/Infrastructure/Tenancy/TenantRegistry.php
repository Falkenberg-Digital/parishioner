<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Tenancy\HostName;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantStatus;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * The tenant registry in the central database: tenants and their host names, nothing else
 * (NFR-TEN-013, ADR-0031 item 2). The database password is stored encrypted with the application
 * key, which is not in the database.
 */
final readonly class TenantRegistry
{
    public function __construct(private ConnectionInterface $central, private StringEncrypter $encrypter) {}

    public function forHost(string $host): ?Tenant
    {
        $host = HostName::normalise($host);
        if ($host === null) {
            return null;
        }
        $row = $this->central->table('tenants')
            ->join('tenant_hosts', 'tenant_hosts.tenant_id', '=', 'tenants.id')
            ->where('tenant_hosts.host', $host)
            ->select('tenants.*')
            ->first();

        return $row === null ? null : $this->tenant($row);
    }

    public function find(int $id): ?Tenant
    {
        $row = $this->central->table('tenants')->where('id', $id)->first();

        return $row === null ? null : $this->tenant($row);
    }

    public function findByKey(string $key): ?Tenant
    {
        $row = $this->central->table('tenants')->where('key', $key)->first();

        return $row === null ? null : $this->tenant($row);
    }

    /** @return list<Tenant> every registered tenant, in the order they were registered */
    public function all(): array
    {
        return array_values($this->central->table('tenants')->orderBy('id')->get()->map($this->tenant(...))->all());
    }

    /** @return list<string> */
    public function hosts(Tenant $tenant): array
    {
        return array_values(array_map(
            static fn (mixed $host): string => is_string($host) ? $host : '',
            $this->central->table('tenant_hosts')->where('tenant_id', $tenant->id)->orderBy('host')->pluck('host')->all(),
        ));
    }

    /** @param list<string> $hosts */
    public function register(string $key, string $database, string $username, #[SensitiveParameter] string $password, array $hosts, DateTimeImmutable $at): Tenant
    {
        Tenant::assertKey($key);
        $names = [];
        foreach ($hosts as $host) {
            $names[] = HostName::normalise($host) ?? throw new InvalidArgumentException("{$host} is not a host name.");
        }
        if ($names === []) {
            throw new InvalidArgumentException("Tenant {$key} needs at least one host name.");
        }

        return $this->central->transaction(function () use ($key, $database, $username, $password, $names, $at): Tenant {
            $id = $this->central->table('tenants')->insertGetId([
                'key' => $key,
                'status' => TenantStatus::Active->value,
                'database' => $database,
                'username' => $username,
                'password' => $this->encrypter->encryptString($password),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            foreach (array_unique($names) as $host) {
                $this->central->table('tenant_hosts')->insert(['tenant_id' => $id, 'host' => $host, 'created_at' => $at]);
            }

            return new Tenant($id, $key, TenantStatus::Active, $database, $username, $password);
        });
    }

    public function changeStatus(Tenant $tenant, TenantStatus $status, DateTimeImmutable $at): Tenant
    {
        if (! $tenant->status->mayChangeTo($status)) {
            throw new InvalidArgumentException("Tenant {$tenant->key} cannot change from {$tenant->status->value} to {$status->value}.");
        }
        $this->central->table('tenants')->where('id', $tenant->id)->update(['status' => $status->value, 'updated_at' => $at]);

        return $tenant->withStatus($status);
    }

    private function tenant(object $row): Tenant
    {
        $value = static function (string $name) use ($row): string {
            $field = get_object_vars($row)[$name] ?? null;

            return is_scalar($field) ? (string) $field : '';
        };

        return new Tenant(
            (int) $value('id'),
            $value('key'),
            TenantStatus::from($value('status')),
            $value('database'),
            $value('username'),
            $this->encrypter->decryptString($value('password')),
        );
    }
}
