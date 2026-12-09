<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AuditController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Accounts\Infrastructure\SignIn;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Audit\RecordAuditSource;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Security-relevant actions on the web land in the trail, which administrators read (ADR-0035). */
#[CoversClass(RecordAuditSource::class)]
#[CoversClass(AuditController::class)]
#[CoversClass(AccountsServiceProvider::class)]
#[CoversClass(SignIn::class)]
final class AuditTrailTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z')));
    }

    /** @return list<array{string, int|null, string|null}> action, actor and subject, newest first */
    private function trail(): array
    {
        return array_map(
            static fn (AuditRecord $record): array => [$record->action, $record->actorAccount, $record->subjectId],
            $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records,
        );
    }

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    #[Requirement('NFR-SEC-037')]
    public function test_sign_in_failed_sign_in_and_sign_out_are_recorded_with_the_address(): void
    {
        $anna = AccountFactory::new()->create(['username' => 'anna']);

        $this->post(route('login.store'), ['username' => 'anna', 'password' => 'wrong'], ['REMOTE_ADDR' => '192.0.2.7']);
        $this->post(route('login.store'), ['username' => 'nobody', 'password' => 'wrong']);
        $this->post(route('login.store'), ['username' => 'anna', 'password' => 'password'])->assertRedirect();
        $this->post(route('logout'));

        self::assertSame([
            ['accounts.signed-out', $anna->id, (string) $anna->id],
            ['accounts.signed-in', $anna->id, (string) $anna->id],
            ['accounts.sign-in-failed', null, null],
            ['accounts.sign-in-failed', null, (string) $anna->id],
        ], $this->trail());
        $failed = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.sign-in-failed'), 1, 10)->records;
        self::assertSame(['username' => 'anna', 'reason' => 'password'], $failed[1]->after);
        self::assertSame('192.0.2.7', $failed[1]->address);
        self::assertSame(['username' => 'nobody', 'reason' => 'unknown'], $failed[0]->after);
        self::assertStringNotContainsString('wrong', (string) json_encode(array_map(static fn (AuditRecord $record): array => [$record->before, $record->after], $failed)));
    }

    #[Requirement('NFR-SEC-037')]
    public function test_password_and_second_factor_changes_are_recorded_without_their_values(): void
    {
        $anna = AccountFactory::new()->create();
        $this->actingAs($anna)->withSession(['auth.password_confirmed_at' => time()]);

        $this->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Glockenturm-Abendmesse-42',
            'password_confirmation' => 'Glockenturm-Abendmesse-42',
        ])->assertSessionHasNoErrors();
        $this->post(route('two-factor.enable'))->assertRedirect();
        $this->delete(route('two-factor.disable'))->assertRedirect();

        self::assertSame([
            ['accounts.two-factor-disabled', $anna->id, (string) $anna->id],
            ['accounts.two-factor-enabled', $anna->id, (string) $anna->id],
            ['accounts.password-changed', $anna->id, (string) $anna->id],
        ], $this->trail());
        foreach ($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 10)->records as $record) {
            self::assertSame([null, null], [$record->before, $record->after]);
        }
    }

    #[Requirement('NFR-SEC-037')]
    #[Requirement('FR-ADM-029')]
    public function test_a_permission_granted_by_an_administrator_is_recorded_with_the_administrator_and_the_time(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->create(['username' => 'anna']);

        $this->actingAs($admin)->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'news.manage', 'parishes' => []]]], ['REMOTE_ADDR' => '192.0.2.9']);

        $record = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.permissions-changed'), 1, 10)->records[0];
        self::assertSame([$admin->id, (string) $anna->id, '192.0.2.9'], [$record->actorAccount, $record->subjectId, $record->address]);
        self::assertSame('2026-12-07T08:00:00+00:00', $record->occurredAt->format('c'));
        self::assertSame(['grants' => ['news.manage' => []]], $record->after);
    }

    #[Requirement('FR-ADM-034')]
    #[Requirement('NFR-SEC-015')]
    public function test_an_administrator_reads_and_filters_the_trail(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->create(['username' => 'anna']);
        $this->actingAs($admin)->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'news.manage', 'parishes' => []]]]);
        $this->post(route('admin.accounts.deactivate', ['account' => $anna->id]));

        $this->get(route('admin.audit.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Audit')
            ->where('total', 3)
            ->where('page', 1)
            ->where('perPage', AuditController::PER_PAGE)
            ->where('records.0.action', 'accounts.deactivated')
            ->where('records.0.actor', 'admin')
            ->where('records.0.subject', 'anna')
            ->where('records.0.before', ['status' => 'active'])
            ->where('records.0.channel', 'web')
            ->where('records.1.action', 'accounts.permissions-changed')
            ->where('records.1.subject', 'anna')
            ->where('records.2.subject', 'admin')
            ->where('records.2.actor', 'system')
            ->where('records.2.channel', 'console')
            ->where('actions', ['accounts.deactivated', 'accounts.permissions-changed'])
            ->has('accounts', 2)
            ->where('auth.user.permissions', ['tenant.administer']));

        $this->get(route('admin.audit.index', ['action' => 'accounts.deactivated', 'account' => $admin->id, 'from' => strtotime('2026-12-07T00:00:00Z'), 'until' => strtotime('2026-12-08T00:00:00Z')]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 1)
                ->where('filters', ['account' => $admin->id, 'action' => 'accounts.deactivated', 'from' => strtotime('2026-12-07T00:00:00Z'), 'until' => strtotime('2026-12-08T00:00:00Z')]));
        $this->get(route('admin.audit.index', ['from' => strtotime('2026-12-08T00:00:00Z')]))->assertInertia(fn (Assert $page) => $page->where('total', 0)->has('records', 0));
        $this->get(route('admin.audit.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->where('page', 2)->has('records', 0));
        $this->get(route('admin.audit.index', ['action' => 'DROP TABLE']))->assertSessionHasErrors('action');
    }

    #[Requirement('NFR-SEC-039')]
    #[Requirement('INT-EXP-026')]
    public function test_an_administrator_downloads_the_tenants_trail_of_the_filter_as_csv(): void
    {
        $admin = $this->administrator();
        $anna = AccountFactory::new()->create(['username' => 'anna']);
        $this->actingAs($admin)->put(route('admin.accounts.permissions', ['account' => $anna->id]), ['grants' => [['permission' => 'news.manage', 'parishes' => []]]]);
        $this->post(route('admin.accounts.deactivate', ['account' => $anna->id]));
        $this->asTenantB(fn () => $this->app->make(AuditTrail::class)->record('accounts.deactivated', 'account', 99, null, ['name' => 'Fremd']));

        $response = $this->get(route('admin.audit.download'))->assertOk();
        self::assertSame('attachment; filename=Audit-trail_20261207-0900.csv', $response->headers->get('Content-Disposition'));
        self::assertSame('text/csv; charset=utf-8; header=present', $response->headers->get('Content-Type'));
        $lines = explode("\r\n", rtrim($response->streamedContent(), "\r\n"));
        self::assertSame(implode(',', AuditController::COLUMNS), $lines[0]);
        self::assertCount(5, $lines, 'The heading and the four records of this tenant, the download first, none of the other.');
        self::assertStringContainsString(',exports.created,'.$admin->id.',,audit,,,', $lines[1]);
        self::assertStringStartsWith(',2026-12-07T08:00:00Z,accounts.deactivated,'.$admin->id.',,account,'.$anna->id.',"{""status"":""active""}",', substr($lines[2], (int) strpos($lines[2], ',')));
        self::assertStringEndsWith(',web,127.0.0.1', $lines[2]);
        self::assertStringContainsString(',accounts.permissions-changed,', $lines[3]);
        self::assertStringNotContainsString('Fremd', $response->streamedContent());

        // The seventh of December in Zurich.
        $filtered = $this->get(route('admin.audit.download', ['action' => 'accounts.deactivated', 'from' => strtotime('2026-12-06T23:00:00Z'), 'until' => strtotime('2026-12-07T23:00:00Z')]));
        self::assertSame('attachment; filename=Audit-trail_2026-12-07-2026-12-07_20261207-0900.csv', $filtered->headers->get('Content-Disposition'));
        self::assertCount(2, explode("\r\n", rtrim($filtered->streamedContent(), "\r\n")));

        // The download itself is recorded, with the account and the format only.
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'exports.created'), 1, 10)->records;
        self::assertCount(2, $records);
        self::assertSame(['audit', null, ['format' => 'csv', 'account' => $admin->id]], [$records[0]->subjectType, $records[0]->subjectId, $records[0]->after]);

        $this->get(route('admin.audit.download', ['action' => 'DROP TABLE']))->assertSessionHasErrors('action');
        $this->actingAs($anna)->get(route('admin.audit.download'))->assertForbidden();
    }

    #[Requirement('NFR-SEC-012')]
    public function test_the_trail_is_closed_to_accounts_that_do_not_administer_the_tenant(): void
    {
        $this->actingAs(AccountFactory::new()->create())->get(route('admin.audit.index'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.audit.index'))->assertRedirect(route('login'));
    }
}
