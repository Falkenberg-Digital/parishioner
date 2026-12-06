<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\People\Contracts\People;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Database\Seeder;

/**
 * The local sign-in account `test` with the password `parishioner-dev` in every registered tenant
 * (ADR-0031 item 9); seeding twice changes nothing.
 */
class DatabaseSeeder extends Seeder
{
    public const string PASSWORD = 'parishioner-dev';

    public function run(TenantRegistry $registry, Tenancy $tenancy, People $people, Accounts $accounts): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function () use ($people, $accounts): void {
                self::account($people, $accounts, 'test', 'Test', 'User');
            });
        }
    }

    /** Opens an active account with the local password unless the username is taken. */
    public static function account(People $people, Accounts $accounts, string $username, string $firstName, string $lastName): void
    {
        if ($accounts->findByUsername($username) !== null) {
            return;
        }
        $accounts->open($people->register($firstName, $lastName, "{$username}@example.com"), $username, self::PASSWORD, AccountStatus::Active);
    }
}
