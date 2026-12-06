<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantPrefixes;
use App\Platform\Tenancy\TenantStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(TenantPrefixes::class)]
#[UsesClass(Tenant::class)]
final class TenantPrefixesTest extends TestCase
{
    private TenantPrefixes $prefixes;

    private Tenant $baden;

    protected function setUp(): void
    {
        $this->prefixes = new TenantPrefixes('parishioner-cache-', '/srv/storage/app/');
        $this->baden = new Tenant(12, 'baden', TenantStatus::Active, 'baden', 'baden', 'x');
    }

    #[Requirement('NFR-TEN-002')]
    public function test_every_tenant_has_a_cache_prefix_of_its_own(): void
    {
        $wettingen = new Tenant(13, 'wettingen', TenantStatus::Active, 'w', 'w', 'x');

        self::assertSame('parishioner-cache-tenant-12:', $this->prefixes->cache($this->baden));
        self::assertSame('parishioner-cache-tenant-13:', $this->prefixes->cache($wettingen));
        self::assertSame('parishioner-cache-platform:', $this->prefixes->cache(null));
    }

    #[Requirement('NFR-TEN-004')]
    public function test_every_file_of_a_tenant_lies_below_its_key(): void
    {
        self::assertSame('/srv/storage/app/tenants/baden/local', $this->prefixes->storage($this->baden, 'local'));
        self::assertSame('/srv/storage/app/tenants/baden/public', $this->prefixes->storage($this->baden, 'public'));
        self::assertSame('/srv/storage/app/platform/local', $this->prefixes->storage(null, 'local'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'a file of the tenant' => ['/srv/storage/app/tenants/baden/local/exports/list.csv', true];
        yield 'with backslashes' => ['\\srv\\storage\\app\\tenants\\baden\\local\\a.pdf', true];
        yield 'another tenant' => ['/srv/storage/app/tenants/wettingen/local/a.pdf', false];
        yield 'a tenant whose key starts the same' => ['/srv/storage/app/tenants/badenwil/local/a.pdf', false];
        yield 'climbing out' => ['/srv/storage/app/tenants/baden/../wettingen/local/a.pdf', false];
        yield 'climbing out with backslashes' => ['\\srv\\storage\\app\\tenants\\baden\\..\\wettingen\\a.pdf', false];
        yield 'the platform folder' => ['/srv/storage/app/platform/local/a.pdf', false];
        yield 'the tenant folder itself' => ['/srv/storage/app/tenants/baden', false];
    }

    #[DataProvider('paths')]
    #[Requirement('NFR-TEN-004')]
    public function test_a_path_belongs_to_a_tenant_only_inside_its_folder(string $path, bool $owned): void
    {
        self::assertSame($owned, $this->prefixes->owns($this->baden, $path));
    }

    public function test_a_trailing_slash_on_the_storage_root_makes_no_difference(): void
    {
        $prefixes = new TenantPrefixes('c-', '/srv/storage/app');

        self::assertSame('/srv/storage/app/tenants/baden/local', $prefixes->storage($this->baden, 'local'));
        self::assertTrue($prefixes->owns($this->baden, '/srv/storage/app/tenants/baden/local/a'));
    }
}
