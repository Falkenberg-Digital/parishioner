<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Localisation\SetLocale;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Administrators set the tenant's languages and regional formats; every page formats with them (ADR-0038). */
#[CoversClass(RegionalSettingsController::class)]
#[CoversClass(RegionalSettings::class)]
#[CoversClass(HandleInertiaRequests::class)]
#[CoversClass(SetLocale::class)]
#[CoversClass(TenantSettings::class)]
final class RegionalSettingsTest extends TestCase
{
    use TenantDatabases;

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function form(array $changes = []): array
    {
        return [...['enabled' => ['en', 'de', 'fr', 'it'], 'region' => 'CH', 'time_zone' => 'Europe/Zurich', 'date_order' => 'locale', 'week_start' => 1], ...$changes];
    }

    #[Requirement('NFR-I18N-006')]
    #[Requirement('NFR-I18N-014')]
    public function test_a_new_tenant_formats_for_switzerland_with_every_language(): void
    {
        $this->actingAs($this->administrator())->get(route('admin.settings.edit'), ['Accept-Language' => 'de'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Settings')
                ->where('settings', ['enabled' => ['en', 'de', 'fr', 'it'], 'region' => 'CH', 'timeZone' => 'Europe/Zurich', 'dateOrder' => 'locale', 'weekStart' => 1])
                ->where('languages', ['en', 'de', 'fr', 'it'])
                ->where('dateOrders', RegionalPreferences::DATE_ORDERS)
                ->where('zones', fn ($zones): bool => in_array('America/New_York', $zones->all(), true))
                ->where('formatting', ['locale' => 'de-CH', 'timeZone' => 'Europe/Zurich', 'dateOrder' => 'locale', 'weekStart' => 1]));
    }

    #[Requirement('NFR-I18N-003')]
    #[Requirement('NFR-I18N-006')]
    #[Requirement('NFR-I18N-007')]
    #[Requirement('NFR-TEN-005')]
    public function test_an_administrator_changes_the_settings_and_each_change_is_audited(): void
    {
        $this->actingAs($this->administrator())
            ->put(route('admin.settings.update'), self::form(['enabled' => ['en', 'it'], 'region' => 'li', 'time_zone' => 'America/New_York', 'date_order' => 'ymd', 'week_start' => 7]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit'));

        $this->get(route('dashboard'), ['Accept-Language' => 'it'])->assertInertia(fn (Assert $page) => $page
            ->where('i18n.locale', 'it')
            ->where('formatting', ['locale' => 'it-LI', 'timeZone' => 'America/New_York', 'dateOrder' => 'ymd', 'weekStart' => 7]));
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 10)->records;
        $changes = [];
        foreach ($records as $record) {
            $changes[$record->subjectId] = $record->after['value'] ?? null;
        }
        ksort($changes);
        self::assertSame([
            RegionalPreferences::ENABLED => 'en,it',
            RegionalPreferences::REGION => 'LI',
            RegionalPreferences::DATE_ORDER => 'ymd',
            RegionalPreferences::WEEK_START => '7',
            RegionalPreferences::ZONE => 'America/New_York',
        ], $changes);
    }

    #[Requirement('NFR-I18N-002')]
    #[Requirement('NFR-I18N-003')]
    public function test_a_guest_gets_the_best_enabled_language_and_english_when_none_is_enabled(): void
    {
        $this->actingAs($this->administrator())->put(route('admin.settings.update'), self::form(['enabled' => ['de']]));
        $this->post(route('logout'));

        $this->get(route('login'), ['Accept-Language' => 'fr-CH, de;q=0.8'])->assertHeader('Content-Language', 'de');
        $this->get(route('login'), ['Accept-Language' => 'fr-CH, it;q=0.8'])->assertHeader('Content-Language', 'en');
    }

    public function test_unchanged_values_are_not_recorded_again(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->put(route('admin.settings.update'), self::form());
        $this->actingAs($admin)->put(route('admin.settings.update'), self::form());

        self::assertCount(5, $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 20)->records);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalid(): iterable
    {
        yield 'a language that is not shipped' => [['enabled' => ['en', 'es']], 'enabled.1'];
        yield 'no list of languages' => [['enabled' => 'de'], 'enabled'];
        yield 'a region of three letters' => [['region' => 'CHE'], 'region'];
        yield 'an unknown zone' => [['time_zone' => 'Europe/Atlantis'], 'time_zone'];
        yield 'an unknown date order' => [['date_order' => 'dym'], 'date_order'];
        yield 'a week start of eight' => [['week_start' => 8], 'week_start'];
        yield 'a week start of zero' => [['week_start' => 0], 'week_start'];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('invalid')]
    public function test_values_not_understood_are_refused(array $changes, string $field): void
    {
        $this->actingAs($this->administrator())->put(route('admin.settings.update'), self::form($changes))->assertSessionHasErrors($field);

        self::assertSame([], $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 10)->records);
    }

    #[Requirement('NFR-SEC-015')]
    public function test_the_settings_are_closed_to_accounts_that_do_not_administer_the_tenant(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();

        $this->actingAs($account)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($account)->put(route('admin.settings.update'), self::form())->assertForbidden();
    }
}
