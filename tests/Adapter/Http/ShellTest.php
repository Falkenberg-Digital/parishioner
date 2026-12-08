<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Administration\TenantNameController;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Adapters\Http\Settings\ProfileController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Tenancy\TenantNames;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Every signed-in page shows the tenant and the parishes in reach and offers the languages (ADR-0041). */
#[CoversClass(HandleInertiaRequests::class)]
#[CoversClass(TenantName::class)]
#[CoversClass(TenantNameController::class)]
#[CoversClass(RegionalSettingsController::class)]
#[CoversClass(ProfileController::class)]
final class ShellTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'someone'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function parish(string $name, string $code): int
    {
        $parish = $this->app->make(Parishes::class)->add($name, $code);
        self::assertIsInt($parish);

        return $parish;
    }

    #[Requirement('NFR-TEN-012')]
    public function test_the_header_names_the_tenant_by_its_key_until_a_name_is_saved_and_shows_all_parishes(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]))->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tenant', ['name' => 'tenant-a', 'allParishes' => true, 'parishes' => []]));
    }

    #[Requirement('NFR-TEN-012')]
    public function test_the_header_lists_the_parishes_the_grants_name_in_display_order(): void
    {
        $wettingen = $this->parish('Wettingen', 'WET');
        $baden = $this->parish('Baden', 'BAD');
        $this->parish('Ennetbaden', 'ENN');
        $account = $this->account([new Grant(Permission::AdministerTenant, [$wettingen]), new Grant(Permission::ManageNews, [$baden, $wettingen])]);

        $this->actingAs($account)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tenant', ['name' => 'tenant-a', 'allParishes' => false, 'parishes' => ['Wettingen', 'Baden']]));
    }

    #[Requirement('NFR-TEN-012')]
    public function test_an_account_without_a_grant_sees_the_tenant_and_no_parish(): void
    {
        $this->actingAs($this->account([]))->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('tenant', ['name' => 'tenant-a', 'allParishes' => false, 'parishes' => []]));
    }

    public function test_a_guest_page_carries_no_tenant_identity(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('tenant', null)->where('i18n.languages', ['en', 'de', 'fr', 'it']));
    }

    /** ADR-0091: the sign-in page names the tenant of the host, and only the name. */
    public function test_a_guest_page_carries_the_name_of_the_tenant_of_the_host(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('tenantName', 'tenant-a'));
    }

    #[Requirement('NFR-TEN-012')]
    #[Requirement('NFR-TEN-005')]
    public function test_an_administrator_names_the_tenant_and_the_next_page_shows_it(): void
    {
        $administrator = $this->account([new Grant(Permission::AdministerTenant)], 'admin');
        $this->actingAs($administrator)->get(route('admin.settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('name', 'tenant-a')->where('nameLength', TenantNames::LENGTH));

        $this->put(route('admin.settings.name'), ['name' => "  Pastoralraum \n Baden-Wettingen "])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit'));

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('tenant.name', 'Pastoralraum Baden-Wettingen'));
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 10)->records;
        self::assertCount(1, $records);
        self::assertSame(TenantName::KEY, $records[0]->subjectId);
        self::assertSame(['value' => 'Pastoralraum Baden-Wettingen'], $records[0]->after);
    }

    public function test_a_name_that_is_empty_or_too_long_is_refused_and_nothing_changes(): void
    {
        $administrator = $this->account([new Grant(Permission::AdministerTenant)], 'admin');

        $this->actingAs($administrator)->put(route('admin.settings.name'), ['name' => '   '])->assertSessionHasErrors('name');
        $this->put(route('admin.settings.name'), ['name' => str_repeat('a', TenantNames::LENGTH + 1)])
            ->assertSessionHasErrors(['name' => __('admin.settings.name_invalid', ['max' => TenantNames::LENGTH])]);

        self::assertSame('tenant-a', $this->app->make(TenantName::class)->current());
        self::assertSame([], $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 10)->records);
    }

    #[Requirement('NFR-SEC-015')]
    public function test_the_name_is_closed_to_accounts_that_do_not_administer_the_tenant(): void
    {
        $this->actingAs($this->account([new Grant(Permission::ManageNews)]))->put(route('admin.settings.name'), ['name' => 'Taken over'])->assertForbidden();

        self::assertSame('tenant-a', $this->app->make(TenantName::class)->current());
    }

    #[Requirement('NFR-I18N-001')]
    public function test_the_account_menu_switches_the_language_and_returns_to_the_page(): void
    {
        $account = $this->account([]);

        $this->actingAs($account)->from(route('dashboard'))->put(route('profile.language'), ['language' => 'fr'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('i18n.language', 'fr')->where('i18n.locale', 'fr'));
    }
}
