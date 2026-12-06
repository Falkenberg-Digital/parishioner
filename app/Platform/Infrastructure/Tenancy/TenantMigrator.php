<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;

/**
 * Runs the migrations of ADR-0031 item 8 as the migration user of ADR-0019: the central set on the
 * central database, the tenant set on one tenant database at a time.
 */
final readonly class TenantMigrator
{
    public const string CENTRAL = 'database/migrations/central';

    public const string TENANT = 'database/migrations/tenant';

    public function __construct(private Kernel $artisan, private Repository $config, private DatabaseManager $databases) {}

    /** @return int the number of migrations that ran */
    public function central(bool $fresh = false): int
    {
        return $this->migrate('migration', self::CENTRAL, $fresh);
    }

    /** @return int the number of migrations that ran */
    public function tenant(string $database, bool $fresh = false): int
    {
        $this->config->set('database.connections.tenant_migration.database', $database);
        $this->databases->purge('tenant_migration');

        return $this->migrate('tenant_migration', self::TENANT, $fresh);
    }

    private function migrate(string $connection, string $path, bool $fresh): int
    {
        try {
            $before = $fresh ? 0 : $this->recorded($connection);
            $status = $this->artisan->call($fresh ? 'migrate:fresh' : 'migrate', [
                '--database' => $connection,
                '--path' => $path,
                '--force' => true,
            ]);
            if ($status !== 0) {
                throw new MigrationFailed("Migrating {$path} on {$connection} failed: ".trim($this->artisan->output()));
            }

            return $this->recorded($connection) - $before;
        } catch (QueryException $unreachable) {
            throw new MigrationFailed("Migrating {$path} on {$connection} failed: {$unreachable->getPrevious()?->getMessage()}", previous: $unreachable);
        }
    }

    /** The number of migrations the database has recorded as run. */
    private function recorded(string $connection): int
    {
        $database = $this->databases->connection($connection);

        return $database->getSchemaBuilder()->hasTable('migrations') ? $database->table('migrations')->count() : 0;
    }
}
