<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Database;

use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;

/**
 * `php artisan platform:provision-database [names…]`: converts each named database (the central
 * database when none is named) to utf8mb4 while it is empty, as the migration user (ADR-0019).
 * Safe to repeat: a database that is already converted is left alone. The deploy runs it for the
 * central database before every migration (ADR-0021).
 */
final class ProvisionDatabaseCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:provision-database {databases?* : Database names as the provider created them}';

    /** @var string */
    protected $description = 'Convert empty databases from the hosting default utf8mb3 to utf8mb4 (ADR-0019)';

    public function handle(DatabaseManager $databases): int
    {
        $connection = $databases->connection('migration');
        $provisioner = new DatabaseProvisioner(
            $connection,
            config()->string('database.connections.mariadb.charset'),
            config()->string('database.connections.mariadb.collation'),
        );

        $names = $this->argument('databases');
        if ($names === []) {
            $names = [config()->string('database.connections.mariadb.database')];
        }

        $failed = false;
        foreach ($names as $name) {
            try {
                $this->line("{$name}: ".$provisioner->provision($name)->value);
            } catch (ProvisioningRefused $refused) {
                $this->error("{$name}: refused. {$refused->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
