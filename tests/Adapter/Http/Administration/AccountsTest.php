<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Adapters\Http\Settings\SecurityController;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Accounts\Infrastructure\RequireAccountSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Holders of administer tenant manage accounts and their grants; everyone else is refused (ADR-0034). */
#[CoversClass(AccountsController::class)]
#[CoversClass(RequireAccountSetup::class)]
#[CoversClass(AccountsServiceProvider::class)]
#[CoversClass(HandleInertiaRequests::class)]
#[CoversClass(SecurityController::class)]
final class AccountsTest extends TestCase
{
    use TenantDatabases;

    private function permissions(): Permissions
    {
        return $this->app->make(Permissions::class);
    }

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->permissions()->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    private function sessionRow(string $id, int $account): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $account, 'ip_address' => null, 'user_agent' => '', 'payload' => '', 'last_activity' => 1]);
    }

    #[Requirement('NFR-SEC-011')]
    #[Requirement('NFR-SEC-012')]
    public function test_an_account_without_administer_tenant_reaches_no_administration_page(): void
    {
        $account = AccountFactory::new()->create();
        $other = AccountFactory::new()->create();
        $this->permissions()->replace($account->id, [new Grant(Permission::ManageNews)]);
        $this->actingAs($account);

        $this->get(route('admin.accounts.index'))->assertForbidden();
        $this->get(route('admin.accounts.show', ['account' => $other->id]))->assertForbidden();
        $this->put(route('admin.accounts.permissions', ['account' => $account->id]), ['grants' => [['permission' => 'tenant.administer', 'parishes' => []]]])->assertForbidden();
        $this->post(route('admin.accounts.deactivate', ['account' => $other->id]))->assertForbidden();
        $this->post(route('admin.accounts.password', ['account' => $other->id]))->assertForbidden();
        $this->delete(route('admin.accounts.sessions', ['account' => $other->id]))->assertForbidden();

        self::assertFalse($this->permissions()->allows($account->id, Permission::AdministerTenant));
        self::assertSame(AccountStatus::Active, Account::query()->findOrFail($other->id)->status);
    }

    public function test_a_guest_is_sent_to_the_sign_in(): void
    {
        $this->get(route('admin.accounts.index'))->assertRedirect(route('login'));
    }

    #[Requirement('FR-USR-031')]
    #[Requirement('NFR-SEC-015')]
    public function test_an_administrator_lists_the_accounts_and_sees_the_navigation_entry(): void
    {
        $admin = $this->administrator();
        // The list is sorted by family name (ADR-0043), so the people get names that fix the order.
        DB::table('people')->where('id', $admin->person_id)->update(['first_name' => 'Ada', 'last_name' => 'Aebi']);
        $anna = AccountFactory::new()->create(['username' => 'anna', 'person_id' => PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Zehnder'])->id]);
        $this->permissions()->replace($anna->id, [new Grant(Permission::ManageNews)]);

        $this->actingAs($admin)->get(route('admin.accounts.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Accounts')
            ->has('accounts', 2)
            ->where('accounts.0.username', 'admin')
            ->where('accounts.0.twoFactor', true)
            ->where('accounts.1.username', 'anna')
            ->where('accounts.1.permissions', ['news.manage'])
            ->where('auth.user.permissions', ['tenant.administer']));
    }

    #[Requirement('FR-ADM-007')]
    public function test_an_administrator_sees_the_grants_of_an_account_with_the_parishes(): void
    {
        $admin = $this->administrator();
        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        $anna = AccountFactory::new()->create();
        $this->permissions()->replace($anna->id, [new Grant(Permission::CreateBookings, [$baden])]);

        $this->actingAs($admin)->get(route('admin.accounts.show', ['account' => $anna->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Account')
            ->where('account.self', false)
            ->has('permissions', count(Permission::cases()))
            ->where('permissions.0', ['key' => 'bookings.create', 'granted' => true, 'parishes' => [$baden]])
            ->where('permissions.1.granted', false)
            ->where('parishes', [['id' => $baden, 'name' => 'Baden', 'active' => true, 'region' => null]])
            ->where('regions', []));
        $this->get(route('admin.accounts.show', ['account' => 999_999]))->assertNotFound();
    }

    #[Requirement('FR-ADM-009')]
    #[Requirement('NFR-SEC-014')]
    public function test_a_granted_permission_allows_the_next_request_and_a_withdrawn_one_refuses_it_without_a_new_sign_in(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->withTwoFactor()->create();

        $this->actingAs($anna)->get(route('admin.accounts.index'))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'tenant.administer', 'parishes' => []]]])
            ->assertRedirect(route('admin.accounts.show', ['account' => $anna->id]))
            ->assertInertiaFlash('toast.message', __('admin.accounts.permissions_saved'));
        $this->actingAs($anna)->get(route('admin.accounts.index'))->assertOk();

        $this->actingAs($admin)->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => []])->assertRedirect();
        $this->actingAs($anna)->get(route('admin.accounts.index'))->assertForbidden();
    }

    #[Requirement('FR-ADM-007')]
    public function test_grants_are_saved_with_their_parishes_and_invalid_ones_are_refused(): void
    {
        $admin = $this->administrator();
        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        $anna = AccountFactory::new()->create();
        $this->actingAs($admin);

        $this->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [
            ['permission' => 'bookings.create', 'parishes' => [$baden]],
            ['permission' => 'news.manage', 'parishes' => []],
        ]])->assertSessionHasNoErrors();
        self::assertEquals([new Grant(Permission::CreateBookings, [$baden]), new Grant(Permission::ManageNews)], $this->permissions()->grantsOf($anna->id));

        $this->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'everything', 'parishes' => []]]])->assertSessionHasErrors('grants.0.permission');
        $this->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'news.manage', 'parishes' => [$baden + 100]]]])
            ->assertSessionHasErrors(['grants' => __('admin.accounts.unknown_parish')]);
        $this->put(route('admin.accounts.permissions', ['account' => 999_999]), ['grants' => []])->assertNotFound();
        self::assertEquals([new Grant(Permission::CreateBookings, [$baden]), new Grant(Permission::ManageNews)], $this->permissions()->grantsOf($anna->id));
    }

    public function test_an_administrator_keeps_their_own_administration_and_account(): void
    {
        $admin = $this->administrator();
        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        $this->actingAs($admin);

        $this->get(route('admin.accounts.show', ['account' => $admin->id]))->assertInertia(fn (Assert $page) => $page->where('account.self', true));
        $this->put(route('admin.accounts.permissions', ['account' => $admin->id]), ['grants' => []])
            ->assertSessionHasErrors(['grants' => __('admin.accounts.keep_own_administration')]);
        $this->put(route('admin.accounts.permissions', ['account' => $admin->id]), ['grants' => [['permission' => 'tenant.administer', 'parishes' => [$baden]]]])
            ->assertSessionHasErrors('grants');
        $this->post(route('admin.accounts.deactivate', ['account' => $admin->id]))->assertSessionHasErrors('status');
        $this->post(route('admin.accounts.password', ['account' => $admin->id]))->assertSessionHasErrors('password');

        self::assertTrue($this->permissions()->allows($admin->id, Permission::AdministerTenant));
        self::assertSame(AccountStatus::Active, Account::query()->findOrFail($admin->id)->status);

        $this->put(route('admin.accounts.permissions', ['account' => $admin->id]), ['grants' => [
            ['permission' => 'tenant.administer', 'parishes' => []],
            ['permission' => 'news.manage', 'parishes' => []],
        ]])->assertSessionHasNoErrors();
        self::assertTrue($this->permissions()->allows($admin->id, Permission::ManageNews));
    }

    #[Requirement('FR-USR-033')]
    #[Requirement('NFR-SEC-043')]
    public function test_an_administrator_deactivates_and_reactivates_an_account_which_keeps_its_grants(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->create();
        $this->permissions()->replace($anna->id, [new Grant(Permission::ManageNews)]);
        $this->sessionRow('anna-laptop', $anna->id);

        $this->actingAs($admin)->post(route('admin.accounts.deactivate', ['account' => $anna->id]))
            ->assertRedirect(route('admin.accounts.show', ['account' => $anna->id]))
            ->assertInertiaFlash('toast.message', __('admin.accounts.deactivated'));
        self::assertSame(AccountStatus::Deactivated, Account::query()->findOrFail($anna->id)->status);
        self::assertSame(0, DB::table('sessions')->where('user_id', $anna->id)->count());
        self::assertFalse($this->permissions()->allows($anna->id, Permission::ManageNews));

        $this->post(route('admin.accounts.reactivate', ['account' => $anna->id]))
            ->assertInertiaFlash('toast.message', __('admin.accounts.reactivated'));
        self::assertTrue($this->permissions()->allows($anna->id, Permission::ManageNews));
        $this->post(route('admin.accounts.reactivate', ['account' => 999_999]))->assertNotFound();
    }

    #[Requirement('NFR-SEC-044')]
    #[Requirement('FR-USR-007')]
    public function test_an_administrator_resets_a_password_without_storing_it_and_ends_the_sessions(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->create(['username' => 'anna']);
        $this->sessionRow('anna-laptop', $anna->id);

        $password = '';
        $response = $this->actingAs($admin)->post(route('admin.accounts.password', ['account' => $anna->id]))->assertOk();
        $response->assertInertia(function (Assert $page) use (&$password): void {
            $page->component('admin/AccountPassword')->where('account.username', 'anna');
            $password = $page->toArray()['props']['password'];
        });
        self::assertIsString($password);
        self::assertTrue(Hash::check($password, Account::query()->findOrFail($anna->id)->password));
        self::assertStringNotContainsString($password, (string) json_encode(session()->all()));
        self::assertSame(0, DB::table('sessions')->where('user_id', $anna->id)->count());

        $this->sessionRow('anna-phone', $anna->id);
        $this->delete(route('admin.accounts.sessions', ['account' => $anna->id]))
            ->assertRedirect(route('admin.accounts.show', ['account' => $anna->id]))
            ->assertInertiaFlash('toast.message', __('admin.accounts.sessions_ended'));
        self::assertSame(0, DB::table('sessions')->where('user_id', $anna->id)->count());
    }

    #[Requirement('NFR-SEC-044')]
    public function test_an_account_with_a_one_time_password_must_change_it_before_anything_else(): void
    {
        $anna = AccountFactory::new()->create(['must_change_password' => true]);
        $this->actingAs($anna)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->getJson(route('dashboard'))->assertForbidden();
        $this->get(route('security.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mustChangePassword', true)
            ->where('twoFactorRequired', false));

        $this->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Glockenturm-Abendmesse-42',
            'password_confirmation' => 'Glockenturm-Abendmesse-42',
        ])->assertSessionHasNoErrors();
        // A real request loads the account again; the test's instance is refreshed instead.
        $anna->refresh();
        $this->get(route('dashboard'))->assertOk();
    }

    #[Requirement('NFR-SEC-009')]
    public function test_an_administrator_without_a_second_factor_must_enrol_one_first(): void
    {
        $admin = AccountFactory::new()->create();
        $this->permissions()->replace($admin->id, [new Grant(Permission::AdministerTenant)]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('admin.accounts.index'))->assertRedirect(route('security.edit'));
        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mustChangePassword', false)
            ->where('twoFactorRequired', true));

        $this->actingAs(AccountFactory::new()->create())->get(route('dashboard'))->assertOk();
    }
}
