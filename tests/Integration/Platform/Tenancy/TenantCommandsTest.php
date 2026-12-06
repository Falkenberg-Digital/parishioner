<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Tenancy;

use App\Platform\Infrastructure\Tenancy\CreateTenantCommand;
use App\Platform\Infrastructure\Tenancy\MigrateCommand;
use App\Platform\Infrastructure\Tenancy\MigrationFailed;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\TenantMigrator;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Infrastructure\Tenancy\TenantStatusCommand;
use App\Platform\Tenancy\TenantStatus;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The operator commands of ADR-0031: onboarding a tenant into an empty database the hosting
 * created (provision_scratch stands in for it), its lifecycle, and the migration of every
 * database. Each command records what it did (NFR-OPS-020).
 */
#[CoversClass(CreateTenantCommand::class)]
#[CoversClass(TenantStatusCommand::class)]
#[CoversClass(MigrateCommand::class)]
#[CoversClass(TenantMigrator::class)]
#[CoversClass(MigrationFailed::class)]
#[CoversClass(OperationLog::class)]
final class TenantCommandsTest extends TestCase
{
    use TenantDatabases;

    private const string SCRATCH = 'provision_scratch';

    private ConnectionInterface $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migration = DB::connection('migration');
        $this->resetScratch();
    }

    protected function tearDown(): void
    {
        $this->resetScratch();
        parent::tearDown();
    }

    private function resetScratch(): void
    {
        $tables = $this->migration->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [self::SCRATCH]);
        $this->migration->statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $this->migration->statement('DROP TABLE `'.self::SCRATCH.'`.`'.$table->name.'`');
        }
        $this->migration->statement('SET FOREIGN_KEY_CHECKS = 1');
        $this->migration->statement('ALTER DATABASE `'.self::SCRATCH.'` CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci');
    }

    /** @return array<string, mixed> */
    private function onboarding(array $options = []): array
    {
        return [
            'key' => 'baden',
            '--host' => ['baden.example.ch', 'pfarrei-baden.example.ch'],
            '--database' => self::SCRATCH,
            '--username' => 'tenant_a',
            '--operator' => 'ops@example.ch',
            ...$options,
        ];
    }

    /** @return list<string> */
    private function scratchTables(): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->name,
            $this->migration->select('SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [self::SCRATCH]),
        );
    }

    #[Requirement('NFR-TEN-010')]
    #[Requirement('NFR-OPS-020')]
    public function test_onboarding_converts_and_migrates_the_database_registers_the_hosts_and_records_it(): void
    {
        $this->artisan('platform:tenant-create', $this->onboarding())
            ->expectsQuestion('Password of the tenant database user', 'onboarding-password')
            ->expectsOutput('baden: registered on baden.example.ch, pfarrei-baden.example.ch, database migrated.')
            ->assertSuccessful();

        $registry = $this->app->make(TenantRegistry::class);
        $baden = $registry->findByKey('baden');
        self::assertNotNull($baden);
        self::assertSame([self::SCRATCH, 'tenant_a', 'onboarding-password', TenantStatus::Active], [$baden->database, $baden->username, $baden->password(), $baden->status]);
        self::assertSame($baden->id, $registry->forHost('pfarrei-baden.example.ch')?->id);
        self::assertContains('accounts', $this->scratchTables());
        self::assertSame('utf8mb4', $this->migration->selectOne('SELECT DEFAULT_CHARACTER_SET_NAME AS charset FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [self::SCRATCH])?->charset);
        $records = $this->app->make(OperationLog::class)->forTenant($baden);
        self::assertSame([['ops@example.ch', 'tenant.create', 'succeeded']], array_map(static fn (array $row): array => [$row['operator'], $row['action'], $row['outcome']], $records));
        self::assertNotSame('', $records[0]['occurred_at']);
    }

    #[Requirement('NFR-TEN-010')]
    public function test_onboarding_the_same_tenant_again_changes_nothing(): void
    {
        $this->artisan('platform:tenant-create', $this->onboarding())->expectsQuestion('Password of the tenant database user', 'pw')->assertSuccessful();

        $this->artisan('platform:tenant-create', $this->onboarding())->expectsOutput('baden: already registered.')->assertSuccessful();
        $this->artisan('platform:tenant-create', $this->onboarding(['--database' => 'other']))
            ->expectsOutputToContain('baden is already registered with another database.')
            ->assertFailed();

        self::assertCount(3, $this->app->make(TenantRegistry::class)->all());
    }

    #[Requirement('NFR-TEN-010')]
    public function test_a_database_that_already_holds_tables_is_refused_and_the_refusal_is_recorded(): void
    {
        $this->migration->statement('CREATE TABLE `'.self::SCRATCH.'`.`planted` (id INT)');

        $this->artisan('platform:tenant-create', $this->onboarding())
            ->expectsQuestion('Password of the tenant database user', 'pw')
            ->expectsOutputToContain('baden: ')
            ->assertFailed();

        self::assertNull($this->app->make(TenantRegistry::class)->findByKey('baden'));
        self::assertSame(['planted'], $this->scratchTables());
        self::assertSame(
            ['ops@example.ch', 'tenant.create', 'failed'],
            array_values((array) DB::connection('central')->table('platform_operations')->select('operator', 'action', 'outcome')->first()),
        );
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function incompleteOnboardings(): iterable
    {
        yield 'invalid key' => [['key' => 'Baden'], 'Baden is not a tenant key'];
        yield 'no operator' => [['--operator' => ' '], '--operator is required.'];
        yield 'no database' => [['--database' => null], '--database is required.'];
        yield 'no user' => [['--username' => ''], '--username is required.'];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('incompleteOnboardings')]
    public function test_an_incomplete_onboarding_is_refused_before_anything_is_changed(array $options, string $error): void
    {
        $this->artisan('platform:tenant-create', $this->onboarding($options))->expectsOutputToContain($error)->assertFailed();

        self::assertCount(2, $this->app->make(TenantRegistry::class)->all());
        self::assertSame([], $this->scratchTables());
    }

    #[Requirement('FR-ADM-001')]
    #[Requirement('FR-ADM-002')]
    #[Requirement('NFR-OPS-020')]
    public function test_suspending_a_tenant_ends_its_sessions_and_records_the_change(): void
    {
        $session = static fn (string $id): array => ['id' => $id, 'user_id' => null, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => 0];
        DB::table('sessions')->insert($session('a-session'));
        $this->asTenantB(static fn (): bool => DB::table('sessions')->insert($session('b-session')));

        $this->artisan('platform:tenant-status', ['key' => 'tenant-a', 'status' => 'suspended', '--operator' => 'ops@example.ch'])
            ->expectsOutput('tenant-a: active -> suspended')
            ->assertSuccessful();

        self::assertSame(TenantStatus::Suspended, $this->app->make(TenantRegistry::class)->find($this->tenantA->id)?->status);
        self::assertSame(0, DB::connection('migration')->table('parishioner_test_a.sessions')->count());
        self::assertSame(1, DB::connection('migration')->table('parishioner_test_b.sessions')->count());
        self::assertSame('tenant.status.suspended', $this->app->make(OperationLog::class)->forTenant($this->tenantA)[0]['action']);

        $this->artisan('platform:tenant-status', ['key' => 'tenant-a', 'status' => 'active', '--operator' => 'ops@example.ch'])
            ->expectsOutput('tenant-a: suspended -> active')
            ->assertSuccessful();
        self::assertSame(TenantStatus::Active, $this->app->make(TenantRegistry::class)->find($this->tenantA->id)?->status);
    }

    #[Requirement('FR-ADM-001')]
    public function test_a_change_to_the_current_status_is_refused_and_recorded_as_failed(): void
    {
        $this->artisan('platform:tenant-status', ['key' => 'tenant-a', 'status' => 'active', '--operator' => 'ops@example.ch'])
            ->expectsOutputToContain('Tenant tenant-a cannot change from active to active.')
            ->assertFailed();

        self::assertSame('failed', $this->app->make(OperationLog::class)->forTenant($this->tenantA)[0]['outcome']);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidStatusChanges(): iterable
    {
        yield 'no operator' => [['key' => 'tenant-a', 'status' => 'closed'], '--operator is required.'];
        yield 'unknown status' => [['key' => 'tenant-a', 'status' => 'paused', '--operator' => 'ops'], 'The status is one of active, suspended and closed.'];
        yield 'unknown tenant' => [['key' => 'wettingen', 'status' => 'closed', '--operator' => 'ops'], 'No tenant is registered under that key.'];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('invalidStatusChanges')]
    public function test_an_invalid_status_change_is_refused(array $arguments, string $error): void
    {
        $this->artisan('platform:tenant-status', $arguments)->expectsOutputToContain($error)->assertFailed();

        self::assertSame(TenantStatus::Active, $this->app->make(TenantRegistry::class)->find($this->tenantA->id)?->status);
        self::assertSame(0, DB::connection('central')->table('platform_operations')->count());
    }

    #[Requirement('NFR-OPS-001')]
    public function test_migrating_reaches_the_central_database_and_every_tenant_database(): void
    {
        $this->artisan('platform:migrate')
            ->expectsOutput('central: nothing to migrate')
            ->expectsOutput('tenant-a: nothing to migrate')
            ->expectsOutput('tenant-b: nothing to migrate')
            ->assertSuccessful();

        $this->migration->statement('DELETE FROM `parishioner_test_b`.`migrations` WHERE migration LIKE ?', ['%create_cache_table']);
        $this->migration->statement('DROP TABLE `parishioner_test_b`.`cache`');
        $this->migration->statement('DROP TABLE `parishioner_test_b`.`cache_locks`');

        $this->artisan('platform:migrate')
            ->expectsOutput('tenant-a: nothing to migrate')
            ->expectsOutput('tenant-b: 1 migration')
            ->assertSuccessful();
    }

    #[Requirement('NFR-OPS-001')]
    public function test_a_failing_tenant_migration_stops_the_run_with_an_error(): void
    {
        $this->app->make(TenantRegistry::class)->register('broken', 'no_such_database', 'u', 'pw', ['broken.example.ch'], new DateTimeImmutable('2026-12-06T09:00:00Z'));

        $this->artisan('platform:migrate')
            ->expectsOutputToContain('no_such_database')
            ->assertFailed();
    }

    public function test_dropping_every_tenant_table_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('platform:migrate', ['--fresh' => true])
            ->expectsOutput('--fresh drops every table and is refused in production.')
            ->assertFailed();
    }
}
