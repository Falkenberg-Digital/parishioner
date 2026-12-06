<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Database\Seeder;

/**
 * In every registered tenant: the local sign-in account `test` with the password `parishioner-dev`
 * (ADR-0031 item 9), the account `admin` with the same password that administers the tenant and
 * enrols a second factor at its first sign-in (ADR-0034), and one parish. Seeding twice changes
 * nothing.
 */
class DatabaseSeeder extends Seeder
{
    public const string PASSWORD = 'parishioner-dev';

    public function run(TenantRegistry $registry, Tenancy $tenancy, People $people, Accounts $accounts, Permissions $permissions, Parishes $parishes): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function () use ($people, $accounts, $permissions, $parishes, $tenant): void {
                self::account($people, $accounts, 'test', 'Test', 'User');
                $admin = self::account($people, $accounts, 'admin', 'Admin', 'User');
                $permissions->replace($admin, [new Grant(Permission::AdministerTenant)]);
                if ($parishes->all() === []) {
                    $code = substr((string) preg_replace('/[^A-Za-z0-9]/', '', $tenant->key), 0, 10);
                    $parishes->add('Parish '.$tenant->key, $code === '' ? 'P1' : $code);
                }
            });
        }
    }

    /** Opens an active account with the local password unless the username is taken; returns its id. */
    public static function account(People $people, Accounts $accounts, string $username, string $firstName, string $lastName): int
    {
        return $accounts->findByUsername($username)->id
            ?? $accounts->open($people->register($firstName, $lastName, "{$username}@example.com"), $username, self::PASSWORD, AccountStatus::Active);
    }
}
