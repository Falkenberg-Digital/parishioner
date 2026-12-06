<?php

declare(strict_types=1);

namespace Tests\Integration\Platform;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * ADR-0019 items 2 and 4: runtime users may read and write rows but not change the schema, and
 * every table and text column the migrations create is utf8mb4.
 */
#[CoversNothing]
#[Requirement('NFR-TEN-002')]
#[Requirement('NFR-SEC-040')]
final class DatabaseUsersTest extends TestCase
{
    use TenantDatabases;

    /** @return iterable<string, array{string, string, string}> */
    public static function runtimeUsers(): iterable
    {
        yield 'tenant a' => ['tenant_a', 'tenant_a', 'TENANT_A_DB_PASSWORD'];
        yield 'tenant b' => ['tenant_b', 'tenant_b', 'TENANT_B_DB_PASSWORD'];
        yield 'test tenant a' => ['tenant_a', 'parishioner_test_a', 'TENANT_A_DB_PASSWORD'];
        yield 'test tenant b' => ['tenant_b', 'parishioner_test_b', 'TENANT_B_DB_PASSWORD'];
        yield 'replica' => ['replica_app', 'replica', 'REPLICA_DB_PASSWORD'];
    }

    #[DataProvider('runtimeUsers')]
    public function test_a_runtime_user_cannot_create_a_table(string $user, string $database, string $passwordKey): void
    {
        $password = env($passwordKey);
        self::assertIsString($password);
        $host = (string) config('database.connections.central.host');
        $pdo = new PDO("mysql:host={$host};dbname={$database}", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        self::assertSame('1', (string) $pdo->query('SELECT 1')?->fetchColumn());

        try {
            $pdo->exec('CREATE TABLE planted (id INT)');
            self::fail("{$user} must not create a table in {$database}.");
        } catch (PDOException $refused) {
            self::assertStringContainsString('CREATE command denied', $refused->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function migratedDatabases(): iterable
    {
        yield 'central' => ['migration'];
        yield 'tenant' => ['tenant'];
    }

    #[DataProvider('migratedDatabases')]
    public function test_every_table_and_text_column_is_utf8mb4(string $connection): void
    {
        $database = DB::connection($connection)->getDatabaseName();
        self::assertNotEmpty(DB::connection('migration')->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$database]));

        $tables = DB::connection('migration')->select(
            "SELECT TABLE_NAME AS name, TABLE_COLLATION AS collation FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_COLLATION NOT LIKE 'utf8mb4%'",
            [$database],
        );
        $columns = DB::connection('migration')->select(
            "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) AS name, CHARACTER_SET_NAME AS charset FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND CHARACTER_SET_NAME IS NOT NULL AND CHARACTER_SET_NAME <> 'utf8mb4'",
            [$database],
        );

        self::assertSame([], $tables, 'Tables that are not utf8mb4.');
        self::assertSame([], $columns, 'Text columns that are not utf8mb4.');
    }
}
