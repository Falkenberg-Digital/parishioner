<?php

declare(strict_types=1);

namespace Tests\Integration\Platform;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Support\Requirement;
use Tests\TestCase;

/**
 * L2: the local database runs with the production server settings, and the application's own
 * connection overrides the ones that would hurt it (utf8mb4, UTC, strict mode).
 */
#[CoversNothing]
#[Requirement('NFR-MNT-008')]
final class DatabaseSettingsTest extends TestCase
{
    private function variable(string $name, string $scope = 'GLOBAL'): string
    {
        self::assertMatchesRegularExpression('/^[a-z_]+$/', $name);
        $row = DB::selectOne("SELECT @@{$scope}.{$name} AS value");
        self::assertIsObject($row, "Variable {$name} not found.");

        return (string) $row->value;
    }

    public function test_the_server_runs_with_the_production_settings(): void
    {
        self::assertStringStartsWith('10.11.', $this->variable('version'));
        self::assertSame('utf8mb3', $this->variable('character_set_server'));
        self::assertSame('utf8mb3_general_ci', $this->variable('collation_server'));
        self::assertSame('NO_ENGINE_SUBSTITUTION', $this->variable('sql_mode'));
        self::assertSame('60', $this->variable('wait_timeout'));
        self::assertSame('38', $this->variable('max_user_connections'));
        self::assertSame('0', $this->variable('lower_case_table_names'));
        self::assertSame('OFF', $this->variable('event_scheduler'));
        self::assertSame('CET', $this->variable('time_zone') === 'SYSTEM' ? $this->variable('system_time_zone') : $this->variable('time_zone'));
    }

    public function test_the_application_connection_uses_utf8mb4_utc_and_strict_mode(): void
    {
        self::assertSame('utf8mb4', $this->variable('character_set_connection', 'SESSION'));
        self::assertSame('+00:00', $this->variable('time_zone', 'SESSION'));
        self::assertStringContainsString('STRICT_TRANS_TABLES', $this->variable('sql_mode', 'SESSION'));
        self::assertSame('utf8mb4', DB::selectOne('SELECT @@character_set_database AS c')->c);
    }

    public function test_each_tenant_database_has_its_own_user(): void
    {
        foreach (['tenant_a', 'tenant_b'] as $tenant) {
            $password = env(strtoupper($tenant).'_DB_PASSWORD');
            self::assertIsString($password);
            $host = (string) config('database.connections.mariadb.host');
            $pdo = new \PDO("mysql:host={$host};dbname={$tenant}", $tenant, $password);
            $databases = $pdo->query('SHOW DATABASES')?->fetchAll(\PDO::FETCH_COLUMN) ?: [];

            self::assertContains($tenant, $databases);
            self::assertNotContains('parishioner', $databases, "{$tenant} must not see the central database.");
        }
    }
}
