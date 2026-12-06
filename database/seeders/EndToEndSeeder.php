<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\People\Contracts\People;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Localisation\RegionalPreferences;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One sign-in account per end-to-end journey in every registered tenant, so parallel journeys do
 * not share the sign-in delays of one account; and an administrator, `e2e-admin`, whose second
 * factor is enrolled with a key the end-to-end suite knows (`tests/e2e/totp.ts`) and who holds one
 * access token. Tenant B speaks German for milestone M1. Seeding twice changes nothing.
 */
final class EndToEndSeeder extends Seeder
{
    /** A development value in base32, shared with `tests/e2e/totp.ts`; never used outside the end-to-end suite. */
    public const string TOTP_KEY = 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5CQ';

    public function run(TenantRegistry $registry, Tenancy $tenancy, People $people, Accounts $accounts, Permissions $permissions, AccessTokens $tokens, TenantSettings $settings): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function () use ($tenant, $people, $accounts, $permissions, $tokens, $settings): void {
                foreach (['en', 'de_CH', 'fr', 'it', 'en_XA', 'sessions', 'headers', 'dialogs', 'm1'] as $journey) {
                    DatabaseSeeder::account($people, $accounts, 'e2e-'.strtolower(str_replace('_', '-', $journey)), 'E2E', $journey);
                }
                // The milestone grants this account a permission; every run starts without one.
                $permissions->replace((int) $accounts->findByUsername('e2e-m1')?->id, []);
                // Milestone M1: tenant A speaks English, tenant B German.
                if ($tenant->key === 'tenant-b') {
                    $settings->putMany([RegionalPreferences::ENABLED => 'de']);
                }
                $admin = DatabaseSeeder::account($people, $accounts, 'e2e-admin', 'E2E', 'Administrator');
                $permissions->replace($admin, [new Grant(Permission::AdministerTenant)]);
                DB::table('accounts')->where('id', $admin)->whereNull('two_factor_confirmed_at')->update([
                    'two_factor_secret' => encrypt(self::TOTP_KEY),
                    'two_factor_recovery_codes' => encrypt((string) json_encode(['e2e-recovery-code'])),
                    'two_factor_confirmed_at' => now(),
                ]);
                // One token, so the access tokens page shows a list; its value is never needed.
                if ($tokens->of($admin) === []) {
                    $tokens->issue($admin, TokenKind::Feed, 'list:e2e', 'E2E calendar');
                }
            });
        }
    }
}
