<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Tenancy;

use App\Modules\Accounts\Infrastructure\Account;
use App\Platform\Infrastructure\Tenancy\ResolveTenant;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantJobs;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\TenantStatus;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Jobs\RecordPlatformWork;
use Tests\Support\Jobs\RecordTenantDatabase;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * NFR-TEN-003: two tenants with data; every entry point that exists in this phase (interactive
 * requests and background jobs) tries to reach the other tenant and fails, and a job without a
 * tenant fails instead of falling back to a default database. Later phases add their entry points
 * (feeds, exports, search, the machine interface) here.
 */
#[CoversClass(ResolveTenant::class)]
#[CoversClass(TenantJobs::class)]
#[Requirement('NFR-TEN-003')]
#[Requirement('NFR-TEN-002')]
#[Requirement('NFR-PRIV-021')]
final class TenantIsolationTest extends TestCase
{
    use TenantDatabases;

    /** @var list<string> databases the requests of a test touched */
    private array $touched = [];

    protected function setUp(): void
    {
        parent::setUp();
        RecordTenantDatabase::$seen = [];
        RecordPlatformWork::$ranWithoutTenant = [];

        AccountFactory::new()->create(['username' => 'anna']);
        // The same username in tenant B is another account, with another password.
        $this->asTenantB(static fn () => AccountFactory::new()->create(['username' => 'anna', 'password' => Hash::make('password-of-b')]));
        $this->asTenantB(static fn () => AccountFactory::new()->create(['username' => 'bruno']));

        DB::listen(function (QueryExecuted $query): void {
            $this->touched[] = (string) $query->connection->getDatabaseName();
        });
    }

    private function hostA(string $path): string
    {
        return 'http://tenant-a.localhost'.$path;
    }

    #[Requirement('NFR-TEN-001')]
    public function test_a_host_that_matches_no_tenant_is_refused(): void
    {
        $this->get('http://unknown.localhost/login')->assertNotFound();
        $this->get('http://tenant_a.localhost/login')->assertNotFound();
    }

    #[Requirement('NFR-TEN-001')]
    public function test_the_host_name_alone_selects_the_tenant(): void
    {
        $this->get('http://tenant-b.localhost/login')->assertOk();
        self::assertSame($this->tenantB->id, $this->app->make(CurrentTenant::class)->get()->id);

        $this->get('http://TENANT-A.localhost:8080/login')->assertOk();
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->get()->id);
    }

    #[Requirement('NFR-TEN-001')]
    #[Requirement('FR-USR-002')]
    public function test_a_tenant_named_in_a_parameter_a_path_a_header_or_a_body_field_is_ignored(): void
    {
        $this->post($this->hostA('/login?tenant=tenant-b&tenant_id='.$this->tenantB->id), [
            'username' => 'bruno',
            'password' => 'password',
            'tenant' => 'tenant-b',
            'tenant_id' => $this->tenantB->id,
        ], ['X-Tenant' => 'tenant-b', 'Forwarded' => 'host=tenant-b.localhost']);

        $this->assertGuest();
        $this->get($this->hostA('/tenant-b/login'))->assertNotFound();
        self::assertNotContains('parishioner_test_b', $this->touched);
    }

    #[Requirement('FR-USR-002')]
    public function test_a_signed_in_user_of_tenant_a_reaches_only_tenant_a(): void
    {
        $this->post($this->hostA('/login'), ['username' => 'anna', 'password' => 'password-of-b'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post($this->hostA('/login'), ['username' => 'anna', 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->get($this->hostA('/settings/profile?tenant=tenant-b'))
            ->assertOk()
            ->assertSee('anna')
            ->assertDontSee('bruno');

        self::assertContains('parishioner_test_a', $this->touched);
        self::assertNotContains('parishioner_test_b', $this->touched);
    }

    #[Requirement('FR-ADM-002')]
    public function test_a_tenant_that_is_not_active_serves_nothing_and_is_served_again_once_reactivated(): void
    {
        $registry = $this->app->make(TenantRegistry::class);
        $at = new DateTimeImmutable('2026-12-06T09:00:00Z');

        foreach ([TenantStatus::Suspended, TenantStatus::Closed] as $status) {
            $tenant = $registry->changeStatus($registry->find($this->tenantA->id) ?? $this->tenantA, $status, $at);
            $this->get($this->hostA('/login'))->assertStatus(503);
            $this->post($this->hostA('/login'), ['username' => 'anna', 'password' => 'password'])->assertStatus(503);
            $this->assertGuest();
            $this->get('http://tenant-b.localhost/login')->assertOk();
            $registry->changeStatus($tenant, TenantStatus::Active, $at);
            $this->get($this->hostA('/login'))->assertOk();
        }
    }

    public function test_a_job_runs_for_the_tenant_that_queued_it_and_the_previous_tenant_is_set_again(): void
    {
        $this->asTenantB(static function (): void {
            dispatch(new RecordTenantDatabase)->onConnection('database');
        });
        dispatch(new RecordTenantDatabase)->onConnection('database');

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        self::assertEqualsCanonicalizing(['parishioner_test_b', 'parishioner_test_a'], RecordTenantDatabase::$seen);
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->get()->id);
        self::assertSame(0, DB::connection('central')->table('failed_jobs')->count());
    }

    public function test_a_job_without_a_tenant_fails_with_a_recorded_error_and_processes_no_data(): void
    {
        $this->app->make(Tenancy::class)->set(null);
        dispatch(new RecordTenantDatabase)->onConnection('database');

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        self::assertSame([], RecordTenantDatabase::$seen);
        $failed = DB::connection('central')->table('failed_jobs')->get();
        self::assertCount(1, $failed);
        self::assertStringContainsString('The job '.RecordTenantDatabase::class.' carries no tenant and is not platform work; it was not run.', (string) $failed[0]->exception);
        self::assertNull($this->app->make(CurrentTenant::class)->find());
    }

    #[Requirement('FR-ADM-002')]
    public function test_a_job_of_a_suspended_tenant_fails_and_keeps_its_data(): void
    {
        $this->asTenantB(static function (): void {
            dispatch(new RecordTenantDatabase)->onConnection('database');
        });
        $this->app->make(TenantRegistry::class)->changeStatus($this->tenantB, TenantStatus::Suspended, new DateTimeImmutable('2026-12-06T09:00:00Z'));

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        self::assertSame([], RecordTenantDatabase::$seen);
        self::assertStringContainsString("Tenant {$this->tenantB->id} is suspended and is not served.", (string) DB::connection('central')->table('failed_jobs')->value('exception'));
        self::assertSame(2, $this->asTenantB(static fn (): int => Account::query()->count()));
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->get()->id);
    }

    public function test_platform_work_runs_without_a_tenant(): void
    {
        dispatch(new RecordPlatformWork)->onConnection('database');

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        self::assertSame([true], RecordPlatformWork::$ranWithoutTenant);
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->get()->id);
    }

    public function test_a_job_on_the_synchronous_queue_keeps_the_tenant_of_the_request(): void
    {
        $this->asTenantB(static function (): void {
            dispatch(new RecordTenantDatabase)->onConnection('sync');
        });

        self::assertSame(['parishioner_test_b'], RecordTenantDatabase::$seen);
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->get()->id);
    }
}
