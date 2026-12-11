<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Home;

use App\Adapters\Http\Administration\DefaultStartPageController;
use App\Adapters\Http\Home\HomeController;
use App\Adapters\Http\Home\StartPageRoutes;
use App\Adapters\Http\Settings\StartPageController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\StartPage;
use App\Modules\Accounts\Contracts\StartPages;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\StartPageSettings;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The start page of an account and the tenant's default view (ADR-0097). */
#[CoversClass(HomeController::class)]
#[CoversClass(StartPageRoutes::class)]
#[CoversClass(StartPageController::class)]
#[CoversClass(DefaultStartPageController::class)]
#[CoversClass(StartPageSettings::class)]
final class StartPageTest extends TestCase
{
    use TenantDatabases;

    private Account $user;

    private Account $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = AccountFactory::new()->withTwoFactor()->create();
        $this->administrator = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($this->administrator->id, [new Grant(Permission::AdministerTenant)]);
    }

    #[Requirement('FR-USR-016')]
    #[Requirement('FR-USR-035')]
    public function test_each_start_page_is_stored_with_the_account_and_applies_from_the_next_request(): void
    {
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
        // The home address sends the account to the dashboard when the start page is the default.
        $this->get(route('home'))->assertRedirect(route('dashboard'));
        $this->get(route('start-page.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/StartPage')
            ->where('choice', 'default')
            ->where('choices', ['default', 'week_view', 'day_view', 'main_list', 'message_inbox', 'list_catalogue', 'directory'])
            ->where('tenantDefault', 'default'));

        $addresses = [
            'week_view' => route('calendar.week', absolute: false),
            'day_view' => route('calendar.day', absolute: false),
            'main_list' => route('bookings.index', absolute: false),
            'message_inbox' => route('inbox.index', absolute: false),
            'list_catalogue' => route('lists.index', absolute: false),
            'directory' => route('people.index', absolute: false),
        ];
        foreach ($addresses as $choice => $address) {
            $this->put(route('start-page.update'), ['start_page' => $choice])
                ->assertRedirect(route('start-page.edit'))->assertInertiaFlash('toast.message', __('start_page.saved'));
            self::assertSame($choice, DB::table('accounts')->where('id', $this->user->id)->value('start_page'));
            $this->get(route('home'))->assertRedirect($address);
            // The dashboard is a page of its own and shows whatever the start page is (ADR-0108).
            $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
        }
        $this->put(route('start-page.update'), ['start_page' => 'somewhere'])->assertSessionHasErrors('start_page');
        self::assertSame(6, DB::table('audit_records')->where('action', 'accounts.start_page_changed')->where('subject_id', (string) $this->user->id)->count());

        // Another account keeps its own.
        $this->actingAs($this->administrator)->get(route('home'))->assertRedirect(route('dashboard'));
    }

    #[Requirement('FR-USR-016')]
    public function test_the_default_start_page_follows_the_view_the_tenant_configured(): void
    {
        $this->actingAs($this->user)->put(route('admin.settings.start-page'), ['default_start_page' => 'week_view'])->assertForbidden();
        $this->actingAs($this->administrator);
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('startPage.default', 'default')->has('startPage.choices', 7));
        $this->put(route('admin.settings.start-page'), ['default_start_page' => 'nowhere'])->assertSessionHasErrors('default_start_page');
        $this->put(route('admin.settings.start-page'), ['default_start_page' => 'message_inbox'])
            ->assertRedirect(route('admin.settings.edit'))->assertInertiaFlash('toast.message', __('admin.settings.saved'));

        $this->actingAs($this->user)->get(route('home'))->assertRedirect(route('inbox.index', absolute: false));
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
        $this->get(route('start-page.edit'))->assertInertia(fn (Assert $page) => $page->where('choice', 'default')->where('tenantDefault', 'message_inbox'));
        $pages = $this->app->make(StartPages::class);
        $pages->choose($this->user->id, StartPage::Directory);
        self::assertSame(StartPage::Directory, $pages->landing($this->user->id));
        $pages->choose($this->user->id, StartPage::Default);
        self::assertSame(StartPage::MessageInbox, $pages->landing($this->user->id));
    }
}
