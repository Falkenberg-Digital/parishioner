<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Http\LimitRequests;
use App\Platform\Http\RefuseCredentialsInAddress;
use App\Platform\Http\SecurityHeaders;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The rules a request meets before a module sees it (ADR-0042). */
#[CoversClass(RefuseCredentialsInAddress::class)]
#[CoversClass(LimitRequests::class)]
#[CoversClass(SecurityHeaders::class)]
#[CoversClass(AuditController::class)]
#[CoversClass(RegionalSettingsController::class)]
#[CoversClass(AccountsServiceProvider::class)]
final class RequestRulesTest extends TestCase
{
    use TenantDatabases;

    /** Route parameters that hold a number or an opaque value, never a name, an address or a session. */
    private const array OPAQUE_PARAMETERS = ['account', 'accessToken', 'invitation', 'parish', 'region', 'building', 'group', 'room', 'equipment', 'coupling', 'role', 'service', 'blockReason', 'rentalStatus', 'area', 'criterion', 'list', 'holiday', 'booking', 'series', 'document', 'person', 'entry', 'kind', 'absence', 'handle', 'token', 'signature', 'notice', 'key', 'channel', 'advertisingChannel', 'date', 'post', 'file', 'profile'];

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    /** @return list<AuditRecord> */
    private function audited(string $action): array
    {
        return $this->app->make(AuditTrail::class)->search(new AuditFilter(action: $action), 1, 100)->records;
    }

    /** @return iterable<string, array{string, string}> */
    public static function addressesWithCredentials(): iterable
    {
        yield 'a password' => ['/login?password=Hunter-2', 'password'];
        yield 'a second-factor code' => ['/login?code=123456', 'code'];
        yield 'a token' => ['/dashboard?token=abc', 'token'];
        yield 'the anti-forgery token' => ['/dashboard?_token=abc', '_token'];
    }

    #[DataProvider('addressesWithCredentials')]
    #[Requirement('NFR-SEC-001')]
    #[Requirement('FR-EVT-038')]
    public function test_a_credential_in_the_address_is_refused_and_audited_without_its_value(string $address, string $field): void
    {
        $this->get($address)->assertStatus(400)->assertSee(__('errors.400.title'));

        $records = $this->audited('request.refused');
        self::assertCount(1, $records);
        self::assertSame(['reason' => 'credentials_in_address', 'method' => 'GET', 'fields' => [$field]], $records[0]->after);
        self::assertStringNotContainsString('Hunter-2', (string) json_encode($records[0]));
    }

    #[Requirement('NFR-SEC-001')]
    public function test_a_sign_in_with_the_password_in_the_address_is_refused(): void
    {
        AccountFactory::new()->create(['username' => 'someone']);

        $this->post('/login?username=someone&password=password', [])->assertStatus(400);

        $this->assertGuest();
        self::assertSame(['password'], $this->audited('request.refused')[0]->after['fields'] ?? null);
    }

    #[Requirement('NFR-SEC-002')]
    public function test_the_session_is_never_taken_from_the_address_or_a_form_field(): void
    {
        $session = config()->string('session.cookie');

        $this->get("/login?{$session}=abc")->assertStatus(400);
        $this->post('/login', ['username' => 'someone', 'password' => 'password', $session => 'abc'])->assertStatus(400);

        self::assertCount(2, $this->audited('request.refused'));
    }

    #[Requirement('NFR-SEC-002')]
    public function test_the_session_cookie_is_http_only_same_site_and_secure_over_https(): void
    {
        $secure = $this->get('https://tenant-a.localhost/login')->getCookie(config()->string('session.cookie'), false);
        $plain = $this->get('http://tenant-a.localhost/login')->getCookie(config()->string('session.cookie'), false);

        self::assertNotNull($secure);
        self::assertTrue($secure->isHttpOnly());
        self::assertTrue($secure->isSecure());
        self::assertSame('lax', $secure->getSameSite());
        self::assertNotNull($plain);
        self::assertFalse($plain->isSecure());
    }

    #[Requirement('NFR-SEC-005')]
    public function test_a_state_change_without_the_anti_forgery_token_of_its_own_session_is_refused(): void
    {
        $account = AccountFactory::new()->create();
        // The check is off in the testing environment; this test runs it as the system does.
        $this->app['env'] = 'local';

        $this->actingAs($account)->withSession(['_token' => 'own-session-token'])
            ->put(route('profile.language'), ['language' => 'de'])
            ->assertStatus(419);
        $this->put(route('profile.language'), ['language' => 'de', '_token' => 'token-of-another-session'])->assertStatus(419);
        $this->put(route('profile.language'), ['language' => 'de', '_token' => 'own-session-token'])->assertRedirect();

        $this->app['env'] = 'testing';
        self::assertSame('de', $account->fresh()?->locale);
    }

    #[Requirement('NFR-SEC-023')]
    public function test_a_plain_request_is_sent_to_https_when_the_system_is_served_over_https(): void
    {
        config(['app.url' => 'https://tenant-a.localhost']);

        $this->get('http://tenant-a.localhost/login?next=1')->assertStatus(301)->assertRedirect('https://tenant-a.localhost/login?next=1');
        $this->get('https://tenant-a.localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    #[Requirement('NFR-SEC-036')]
    public function test_a_body_over_the_limit_is_refused_before_any_controller(): void
    {
        $account = $this->administrator();

        $this->actingAs($account)->call('PUT', route('admin.settings.name'), [], [], [], ['CONTENT_TYPE' => 'text/plain', 'CONTENT_LENGTH' => (string) (LimitRequests::BODY_BYTES + 1)], str_repeat('a', LimitRequests::BODY_BYTES + 1))
            ->assertStatus(413)
            ->assertSee(__('errors.413.title'));
        $this->put(route('admin.settings.name'), ['name' => str_repeat('a', 100)])->assertSessionHasNoErrors();
    }

    #[Requirement('NFR-SEC-036')]
    public function test_a_page_number_over_the_limit_is_refused_with_the_limit(): void
    {
        $this->actingAs($this->administrator())
            ->get(route('admin.audit.index', ['page' => AuditController::LAST_PAGE + 1]))
            ->assertSessionHasErrors(['page' => __('validation.max.numeric', ['attribute' => 'page', 'max' => AuditController::LAST_PAGE])]);
        $this->get(route('admin.audit.index', ['page' => AuditController::LAST_PAGE]))->assertOk();
    }

    #[Requirement('FR-USR-005')]
    #[Requirement('NFR-PRIV-007')]
    #[Requirement('NFR-SEC-001')]
    #[Requirement('FR-EVT-038')]
    public function test_no_route_takes_a_name_an_address_or_a_session_in_its_path(): void
    {
        $parameters = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            self::assertInstanceOf(RouteDefinition::class, $route);
            foreach ($route->parameterNames() as $name) {
                $parameters[$name] = $route->uri();
            }
        }

        self::assertSame([], array_diff(array_keys($parameters), self::OPAQUE_PARAMETERS), 'A route takes a parameter that is not an id or an opaque value.');
    }

    #[Requirement('FR-USR-005')]
    #[Requirement('NFR-PRIV-007')]
    #[Requirement('FR-EVT-038')]
    public function test_the_signed_in_pages_put_no_username_address_or_session_into_an_address(): void
    {
        $person = PersonFactory::new()->create(['first_name' => 'Agnes', 'last_name' => 'Marker', 'email' => 'agnes.marker@example.ch']);
        $account = AccountFactory::new()->withTwoFactor()->create(['person_id' => $person->id, 'username' => 'agnes.marker']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        $this->actingAs($account);
        $session = $this->app['session']->getId();
        foreach (['dashboard', 'profile.edit', 'sessions.edit', 'admin.accounts.index', 'admin.audit.index', 'admin.settings.edit'] as $name) {
            $body = (string) $this->get(route($name))->assertOk()->getContent();
            preg_match_all('~(?:https?://[^"\'\s<>]+|(?<=["\'])/[A-Za-z0-9_\-./?=&%]*)~', html_entity_decode($body), $addresses);
            foreach ($addresses[0] as $address) {
                foreach (['agnes.marker', 'Agnes', 'Marker', rawurlencode('agnes.marker@example.ch'), $session] as $value) {
                    self::assertStringNotContainsString($value, $address, "{$name} links to {$address}");
                }
            }
        }
        $this->get(route('admin.accounts.show', $account->id))->assertOk();
    }

    #[Requirement('FR-USR-005')]
    #[Requirement('NFR-SEC-001')]
    #[Requirement('FR-EVT-038')]
    public function test_an_address_copied_from_a_signed_in_browser_grants_nothing_when_signed_out(): void
    {
        $account = $this->administrator();
        $this->actingAs($account)->get(route('admin.accounts.show', $account->id))->assertOk();
        $this->post(route('logout'));

        $this->get(route('admin.accounts.show', $account->id))->assertRedirect(route('login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    #[Requirement('NFR-SEC-027')]
    public function test_markup_in_a_stored_name_reaches_the_page_as_text(): void
    {
        $markup = '</script><script>alert(1)</script><b>Bold</b>';
        $person = PersonFactory::new()->create(['first_name' => $markup, 'last_name' => 'Doe']);
        AccountFactory::new()->create(['person_id' => $person->id, 'username' => 'markup']);

        $body = (string) $this->actingAs($this->administrator())->get(route('admin.accounts.index'))->assertOk()->getContent();

        self::assertStringNotContainsString('<script>alert(1)', $body);
        self::assertStringNotContainsString('<b>Bold</b>', $body);
        $this->get(route('admin.accounts.index'))->assertInertia(fn (Assert $page) => $page->where('accounts', fn ($accounts): bool => in_array("{$markup} Doe", array_column($accounts->all(), 'name'), true)));
    }

    #[Requirement('NFR-PRIV-009')]
    public function test_the_pages_contact_only_the_system_and_administrators_see_the_list_of_other_origins(): void
    {
        $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');
        preg_match_all('~https?://[^\s;]+~', $policy, $origins);
        self::assertSame([], $origins[0]);

        $this->actingAs($this->administrator())->get(route('admin.settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('externalOrigins', []));

        config(['security.external_origins' => ['https://maps.example.ch']]);
        self::assertStringContainsString("img-src 'self' data: https://maps.example.ch", (string) $this->get(route('dashboard'))->headers->get('Content-Security-Policy'));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('externalOrigins', ['https://maps.example.ch']));
    }

    #[Requirement('FR-USR-012')]
    public function test_personal_settings_never_change_the_accounts_permissions(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'ordinary']);
        $permissions = $this->app->make(Permissions::class);
        $permissions->replace($account->id, [new Grant(Permission::CreateBookings)]);
        $before = $permissions->grantsOf($account->id);

        $this->actingAs($account);
        $this->patch(route('profile.update'), ['username' => 'ordinary2', 'permissions' => ['tenant.administer']]);
        $this->put(route('profile.language'), ['language' => 'fr', 'grants' => [['permission' => 'tenant.administer']]]);
        $this->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'A-new-password-42', 'password_confirmation' => 'A-new-password-42', 'permission' => 'tenant.administer']);
        $this->delete(route('sessions.destroy-others'), ['password' => 'A-new-password-42']);

        self::assertEquals($before, $permissions->grantsOf($account->id));
        $this->get(route('admin.settings.edit'))->assertForbidden();
    }

    /** @return iterable<string, array{string, string}> */
    public static function administration(): iterable
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'admin.')) {
                yield (string) $route->getName() => [$route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri())];
            }
        }
    }

    #[Requirement('FR-ADM-035')]
    #[Requirement('NFR-SEC-015')]
    public function test_every_administration_route_refuses_an_account_without_administer_tenant_and_records_it(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::ManageNews)]);
        $routes = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'admin.')) {
                continue;
            }
            $routes++;
            $this->actingAs($account)->call($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()))->assertForbidden();
        }

        self::assertGreaterThan(20, $routes);
        // More refusals than one page holds: count them by the total of the search.
        $page = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'access.refused'), 1, 100);
        self::assertSame($routes, $page->total);
        $refusals = $page->records;
        self::assertSame(['permission', 'tenant.administer', $account->id], [$refusals[0]->subjectType, $refusals[0]->subjectId, $refusals[0]->actorAccount]);
    }
}
