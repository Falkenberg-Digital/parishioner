<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * The local sign-in account in every registered tenant (ADR-0031 item 9); seeding twice changes
 * nothing.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(TenantRegistry $registry, Tenancy $tenancy): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function (): void {
                if (User::query()->where('email', 'test@example.com')->first() === null) {
                    User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
                }
            });
        }
    }
}
