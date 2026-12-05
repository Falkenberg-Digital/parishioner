<?php

declare(strict_types=1);

namespace Tests\Integration\Platform;

use App\Platform\Infrastructure\Database\DatabaseProvisioner;
use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Infrastructure\Database\ProvisioningOutcome;
use App\Platform\Infrastructure\Database\ProvisioningRefused;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\TestCase;

/**
 * ADR-0019 item 1: an empty database that arrived as utf8mb3 is converted to utf8mb4, a converted
 * one is left alone, and a database that already holds a table is refused. Runs against the empty
 * database provision_scratch as the migration user, as on the hosting.
 */
#[CoversClass(DatabaseProvisioner::class)]
#[CoversClass(ProvisionDatabaseCommand::class)]
#[CoversClass(ProvisioningRefused::class)]
#[Requirement('NFR-TEN-002')]
final class DatabaseProvisionerTest extends TestCase
{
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
        $this->migration->statement('DROP TABLE IF EXISTS `'.self::SCRATCH.'`.`planted`');
        $this->migration->statement('ALTER DATABASE `'.self::SCRATCH.'` CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci');
    }

    private function provisioner(): DatabaseProvisioner
    {
        return new DatabaseProvisioner($this->migration, 'utf8mb4', 'utf8mb4_unicode_ci');
    }

    /** @return array{string, string} */
    private function defaults(): array
    {
        $row = $this->migration->selectOne(
            'SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
            [self::SCRATCH],
        );
        self::assertIsObject($row);

        return [(string) $row->charset, (string) $row->collation];
    }

    public function test_the_scratch_database_starts_like_a_new_hosting_database(): void
    {
        self::assertSame(['utf8mb3', 'utf8mb3_general_ci'], $this->defaults());
    }

    public function test_an_empty_database_is_converted_once(): void
    {
        self::assertSame(ProvisioningOutcome::Converted, $this->provisioner()->provision(self::SCRATCH));
        self::assertSame(['utf8mb4', 'utf8mb4_unicode_ci'], $this->defaults());

        self::assertSame(ProvisioningOutcome::AlreadyConverted, $this->provisioner()->provision(self::SCRATCH));
    }

    public function test_a_database_that_holds_a_table_is_refused_and_left_unchanged(): void
    {
        $this->migration->statement('CREATE TABLE `'.self::SCRATCH.'`.`planted` (id INT)');

        try {
            $this->provisioner()->provision(self::SCRATCH);
            self::fail('A database with a table must be refused.');
        } catch (ProvisioningRefused $refused) {
            self::assertStringContainsString('already holds 1 tables', $refused->getMessage());
        }
        self::assertSame(['utf8mb3', 'utf8mb3_general_ci'], $this->defaults());
    }

    public function test_a_database_the_migration_user_cannot_see_is_refused(): void
    {
        $this->expectException(ProvisioningRefused::class);
        $this->expectExceptionMessage('does not exist or the migration user cannot see it');

        $this->provisioner()->provision('no_such_database');
    }

    public function test_a_name_that_is_not_a_plain_identifier_is_refused(): void
    {
        $this->expectException(ProvisioningRefused::class);
        $this->expectExceptionMessage('is not a database name');

        $this->provisioner()->provision('scratch`; DROP DATABASE x; --');
    }

    public function test_the_command_converts_named_databases_and_reports_refusals(): void
    {
        $this->artisan('platform:provision-database', ['databases' => [self::SCRATCH]])
            ->expectsOutput(self::SCRATCH.': converted')
            ->assertSuccessful();

        $this->artisan('platform:provision-database', ['databases' => [self::SCRATCH, 'no_such_database']])
            ->expectsOutput(self::SCRATCH.': already converted')
            ->assertFailed();
    }

    public function test_the_command_defaults_to_the_central_database(): void
    {
        $this->artisan('platform:provision-database')
            ->expectsOutput(config()->string('database.connections.mariadb.database').': already converted')
            ->assertSuccessful();
    }
}
