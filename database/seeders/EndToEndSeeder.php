<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\People\Contracts\People;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Database\Seeder;

/**
 * One sign-in account per end-to-end journey in every registered tenant, so parallel journeys do
 * not share the sign-in delays of one account. Seeding twice changes nothing.
 */
final class EndToEndSeeder extends Seeder
{
    public function run(TenantRegistry $registry, Tenancy $tenancy, People $people, Accounts $accounts): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function () use ($people, $accounts): void {
                foreach (['en', 'de_CH', 'fr', 'it', 'en_XA', 'sessions', 'headers'] as $journey) {
                    DatabaseSeeder::account($people, $accounts, 'e2e-'.strtolower(str_replace('_', '-', $journey)), 'E2E', $journey);
                }
            });
        }
    }
}
