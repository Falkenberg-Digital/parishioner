<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantMigrator;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Tenancy\Tenant;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * The databases of a test that needs them (ADR-0031 item 9): the central test database and the two
 * test tenants A (`tenant-a.localhost`, the host of every test request) and B (`tenant-b.localhost`).
 * The schemas are migrated once per run; before each test every table is emptied, both tenants are
 * registered again and tenant A is set.
 */
trait TenantDatabases
{
    protected Tenant $tenantA;

    protected Tenant $tenantB;

    private static bool $schemasMigrated = false;

    /** @var array<string, array{database: string, username: string, password: string, host: string}> */
    private static array $testTenants = [];

    protected function setUpTenantDatabases(): void
    {
        $migrator = $this->app->make(TenantMigrator::class);
        if (! self::$schemasMigrated) {
            $migrator->central(fresh: true);
            foreach (self::testTenants() as $tenant) {
                $migrator->tenant($tenant['database'], fresh: true);
            }
            self::$schemasMigrated = true;
        }

        $this->emptyTables(DB::connection('migration'));
        foreach (self::testTenants() as $tenant) {
            config(['database.connections.tenant_migration.database' => $tenant['database']]);
            DB::purge('tenant_migration');
            $this->emptyTables(DB::connection('tenant_migration'));
        }

        $registry = $this->app->make(TenantRegistry::class);
        $at = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $registered = [];
        foreach (self::testTenants() as $key => $tenant) {
            $registered[$key] = $registry->register($key, $tenant['database'], $tenant['username'], $tenant['password'], [$tenant['host']], $at);
        }
        $this->tenantA = $registered['tenant-a'];
        $this->tenantB = $registered['tenant-b'];
        $this->app->make(Tenancy::class)->set($this->tenantA);
    }

    /** Runs work as tenant B and sets tenant A again afterwards. */
    protected function asTenantB(callable $work): mixed
    {
        return $this->app->make(Tenancy::class)->run($this->tenantB, $work);
    }

    /** @return array<string, array{database: string, username: string, password: string, host: string}> */
    private static function testTenants(): array
    {
        if (self::$testTenants === []) {
            foreach (['a', 'b'] as $letter) {
                $password = env('TENANT_'.strtoupper($letter).'_DB_PASSWORD');
                self::$testTenants["tenant-{$letter}"] = [
                    'database' => "parishioner_test_{$letter}",
                    'username' => "tenant_{$letter}",
                    'password' => is_string($password) ? $password : '',
                    'host' => "tenant-{$letter}.localhost",
                ];
            }
        }

        return self::$testTenants;
    }

    private function emptyTables(ConnectionInterface $connection): void
    {
        $tables = $connection->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> 'migrations'");
        $connection->statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $connection->statement('TRUNCATE TABLE `'.$table->name.'`');
        }
        $connection->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
}
