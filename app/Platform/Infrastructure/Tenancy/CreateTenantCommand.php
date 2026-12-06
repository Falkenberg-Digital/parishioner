<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Infrastructure\Database\DatabaseProvisioner;
use App\Platform\Infrastructure\Database\ProvisioningRefused;
use App\Platform\Tenancy\Tenant;
use App\Platform\Time\Clock;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use Throwable;

/**
 * `php artisan platform:tenant-create <key> --host=… --database=… --username=… --operator=…`:
 * onboards a tenant whose database and runtime user the hosting has created (NFR-TEN-010,
 * ADR-0031 item 10). Converts the empty database (ADR-0019 item 1), migrates it, registers the
 * tenant with its host names and records the operation. The database user's password is read
 * from standard input (`--password-stdin`) or asked for; it never appears on the command line.
 * Registering a key again with the same database changes nothing.
 */
final class CreateTenantCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:tenant-create
        {key : Lower case letters, digits and inner hyphens}
        {--host=* : A host name the tenant is served on; repeat for several}
        {--database= : The tenant database, as the provider named it}
        {--username= : The tenant database user, as the provider named it}
        {--operator= : Who carries out the onboarding, for the operation record}
        {--password-stdin : Read the database user\'s password from standard input}';

    /** @var string */
    protected $description = 'Onboard a tenant: convert and migrate its database and register its host names (ADR-0031)';

    public function handle(TenantRegistry $registry, TenantMigrator $migrator, OperationLog $operations, DatabaseManager $databases, Clock $clock): int
    {
        $key = $this->text('key');
        $operator = $this->text('operator');
        $database = $this->text('database');
        $username = $this->text('username');
        $hosts = array_values(array_filter($this->option('host'), is_string(...)));

        try {
            Tenant::assertKey($key);
            foreach (['--operator' => $operator, '--database' => $database, '--username' => $username] as $option => $value) {
                if ($value === '') {
                    throw new InvalidArgumentException("{$option} is required.");
                }
            }
        } catch (InvalidArgumentException $invalid) {
            $this->error($invalid->getMessage());

            return self::FAILURE;
        }

        $existing = $registry->findByKey($key);
        if ($existing !== null) {
            if ($existing->database !== $database) {
                $this->error("{$key} is already registered with another database.");

                return self::FAILURE;
            }
            $this->line("{$key}: already registered.");

            return self::SUCCESS;
        }

        $secret = $this->secretValue();
        try {
            (new DatabaseProvisioner($databases->connection('migration'), config()->string('database.connections.central.charset'), config()->string('database.connections.central.collation')))
                ->provision($database);
            $migrator->tenant($database);
            $tenant = $registry->register($key, $database, $username, $secret, $hosts, $clock->now());
        } catch (ProvisioningRefused|InvalidArgumentException|MigrationFailed $refused) {
            $operations->record($registry->findByKey($key), $operator, 'tenant.create', OperationLog::FAILED);
            $this->error("{$key}: {$refused->getMessage()}");

            return self::FAILURE;
        } catch (Throwable $failed) {
            $operations->record($registry->findByKey($key), $operator, 'tenant.create', OperationLog::FAILED);

            throw $failed;
        }

        $operations->record($tenant, $operator, 'tenant.create', OperationLog::SUCCEEDED);
        $this->line("{$key}: registered on ".implode(', ', $registry->hosts($tenant)).', database migrated.');

        return self::SUCCESS;
    }

    private function text(string $name): string
    {
        $value = $name === 'key' ? $this->argument($name) : $this->option($name);

        return is_string($value) ? trim($value) : '';
    }

    private function secretValue(): string
    {
        if ($this->option('password-stdin') === true) {
            return rtrim((string) stream_get_contents(STDIN), "\r\n");
        }
        $answer = $this->secret('Password of the tenant database user');

        return is_string($answer) ? $answer : '';
    }
}
