<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Tenancy;

use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\TenantPrefixes;
use Illuminate\Database\QueryException;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(Tenancy::class)]
#[CoversClass(TenantPrefixes::class)]
final class TenancyTest extends TestCase
{
    use TenantDatabases;

    private Tenancy $tenancy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenancy = $this->app->make(Tenancy::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/tenants/tenant-a'));
        File::deleteDirectory(storage_path('app/tenants/tenant-b'));
        parent::tearDown();
    }

    private function database(): string
    {
        $row = DB::selectOne('SELECT DATABASE() AS name, CURRENT_USER() AS user');

        return is_object($row) ? $row->name.' as '.strtok((string) $row->user, '@') : '';
    }

    #[Requirement('NFR-TEN-002')]
    public function test_the_default_connection_reaches_the_tenant_database_with_the_tenant_user(): void
    {
        self::assertSame('parishioner_test_a as tenant_a', $this->database());

        $this->tenancy->set($this->tenantB);

        self::assertSame('parishioner_test_b as tenant_b', $this->database());
        self::assertSame($this->tenantB, $this->app->make(CurrentTenant::class)->get());
    }

    #[Requirement('NFR-TEN-003')]
    public function test_without_a_tenant_the_default_connection_reaches_no_database(): void
    {
        $this->tenancy->set(null);

        $this->expectException(QueryException::class);
        DB::table('users')->count();
    }

    #[Requirement('NFR-TEN-002')]
    public function test_work_for_another_tenant_restores_the_previous_tenant_also_when_it_fails(): void
    {
        self::assertSame('parishioner_test_b as tenant_b', $this->tenancy->run($this->tenantB, $this->database(...)));
        self::assertSame('parishioner_test_a as tenant_a', $this->database());

        try {
            $this->tenancy->run($this->tenantB, static fn () => throw new RuntimeException('failed'));
        } catch (RuntimeException) {
        }
        self::assertSame('parishioner_test_a as tenant_a', $this->database());
    }

    #[Requirement('NFR-TEN-002')]
    public function test_a_cache_entry_of_one_tenant_is_never_returned_to_another(): void
    {
        foreach (['database', 'array', 'file'] as $store) {
            Cache::store($store)->put('greeting', "from a via {$store}", 60);

            $this->tenancy->run($this->tenantB, function () use ($store): void {
                self::assertNull(Cache::store($store)->get('greeting'), "{$store} store leaks tenant A's entry to tenant B.");
                Cache::store($store)->put('greeting', "from b via {$store}", 60);
            });
        }

        self::assertSame('from a via database', Cache::store('database')->get('greeting'));
        self::assertSame('from a via file', Cache::store('file')->get('greeting'));
        self::assertSame('parishioner-cache-tenant-'.$this->tenantA->id.':', config('cache.prefix'));
    }

    #[Requirement('NFR-TEN-002')]
    public function test_a_cache_store_that_outlives_the_switch_keeps_the_transaction_of_the_tenant_that_is_set(): void
    {
        $store = Cache::store('database');
        $store->put('greeting', 'from a', 60);

        $this->tenancy->run($this->tenantB, static function () use ($store): void {
            DB::transaction(static function () use ($store): void {
                DB::table('cache')->insert(['key' => 'kept', 'value' => '', 'expiration' => 0]);
                $store->forget('greeting');
            });
        });

        $this->tenancy->run($this->tenantB, static function (): void {
            self::assertTrue(DB::table('cache')->where('key', 'kept')->exists());
        });
    }

    #[Requirement('NFR-TEN-002')]
    public function test_a_cache_store_that_outlives_several_switches_reaches_only_the_tenant_that_is_set(): void
    {
        $store = Cache::store('database');
        $this->tenancy->run($this->tenantB, static fn (): bool => $store->put('greeting', 'from b', 60));

        self::assertNull($store->get('greeting'), 'the store still reaches tenant B');
        self::assertSame('from b', $this->tenancy->run($this->tenantB, static fn (): mixed => $store->get('greeting')));
    }

    #[Requirement('NFR-TEN-004')]
    public function test_every_stored_file_lies_below_the_prefix_of_its_tenant(): void
    {
        Storage::disk('local')->put('exports/list.csv', 'a');
        $path = Storage::disk('local')->path('exports/list.csv');

        self::assertSame(storage_path('app/tenants/tenant-a/local/exports/list.csv'), $path);
        self::assertTrue($this->app->make(TenantPrefixes::class)->owns($this->tenantA, $path));
        $this->tenancy->run($this->tenantB, function (): void {
            self::assertFalse(Storage::disk('local')->exists('exports/list.csv'));
            self::assertStringStartsWith(storage_path('app/tenants/tenant-b/'), Storage::disk('public')->path('x'));
        });
        self::assertTrue(Storage::disk('local')->exists('exports/list.csv'));
    }

    #[Requirement('NFR-TEN-002')]
    public function test_file_sessions_lie_in_the_folder_of_their_tenant(): void
    {
        config(['session.driver' => 'file']);
        $this->tenancy->set($this->tenantB);

        $handler = $this->app->make(SessionManager::class)->driver()->getHandler();
        $handler->write('b-session-id', 'b');

        self::assertFileExists(storage_path('app/tenants/tenant-b/sessions/b-session-id'));
        $this->tenancy->set($this->tenantA);
        self::assertSame('', $this->app->make(SessionManager::class)->driver()->getHandler()->read('b-session-id'));
    }

    #[Requirement('NFR-TEN-004')]
    public function test_removing_the_prefix_removes_every_file_of_the_tenant_and_no_other(): void
    {
        Storage::disk('local')->put('a.txt', 'a');
        $this->tenancy->run($this->tenantB, static fn (): bool => Storage::disk('local')->put('b.txt', 'b'));

        File::deleteDirectory(storage_path('app/tenants/tenant-a'));

        self::assertFalse(Storage::disk('local')->exists('a.txt'));
        self::assertTrue($this->tenancy->run($this->tenantB, static fn (): bool => Storage::disk('local')->exists('b.txt')));
    }
}
