<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use Illuminate\Console\Command;

/**
 * `php artisan platform:migrate [--fresh]`: migrates the central database, then every registered
 * tenant's database, one at a time (ADR-0031 item 8, NFR-OPS-001). The deploy runs it before every
 * switch of the code; a tenant migration must therefore work with the code before and after it.
 * `--fresh` (development only) drops the tables of every tenant database first and keeps the
 * central registry, so the tenants stay registered.
 */
final class MigrateCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:migrate {--fresh : Drop every table of every tenant database first; the registry is kept (development only)}';

    /** @var string */
    protected $description = 'Migrate the central database and every tenant database (ADR-0031)';

    public function handle(TenantMigrator $migrator, TenantRegistry $registry): int
    {
        $fresh = $this->option('fresh') === true;
        if ($fresh && $this->laravel->environment('production')) {
            $this->error('--fresh drops every table and is refused in production.');

            return self::FAILURE;
        }

        try {
            $this->line('central: '.$this->summary($migrator->central()));
            foreach ($registry->all() as $tenant) {
                $this->line("{$tenant->key}: ".$this->summary($migrator->tenant($tenant->database, $fresh)));
            }
        } catch (MigrationFailed $failed) {
            $this->error($failed->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function summary(int $ran): string
    {
        return match ($ran) {
            0 => 'nothing to migrate',
            1 => '1 migration',
            default => "{$ran} migrations",
        };
    }
}
