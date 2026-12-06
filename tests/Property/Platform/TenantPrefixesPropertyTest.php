<?php

declare(strict_types=1);

namespace Tests\Property\Platform;

use App\Platform\Tenancy\HostName;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantPrefixes;
use App\Platform\Tenancy\TenantStatus;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/** NFR-TEN-002 and NFR-TEN-004 over generated tenants: no two tenants share a cache prefix or a file. */
#[CoversClass(TenantPrefixes::class)]
#[CoversClass(HostName::class)]
#[UsesClass(Tenant::class)]
final class TenantPrefixesPropertyTest extends TestCase
{
    use TestTrait;

    private static function key(string $seed): string
    {
        return 'k'.substr(preg_replace('/[^a-z0-9]/', '', strtolower($seed)) ?? '', 0, 30).'x';
    }

    #[Requirement('NFR-TEN-002')]
    #[Requirement('NFR-TEN-004')]
    public function test_two_tenants_never_share_a_cache_prefix_or_a_stored_file(): void
    {
        $prefixes = new TenantPrefixes('cache-', '/storage');

        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::choose(1, 100_000), Generators::choose(1, 100_000), Generators::string(), Generators::string(), Generators::string())
            ->then(function (int $idA, int $idB, string $seedA, string $seedB, string $file) use ($prefixes): void {
                $a = new Tenant($idA, self::key($seedA), TenantStatus::Active, 'a', 'a', 'x');
                $b = new Tenant($idB === $idA ? $idA + 1 : $idB, self::key($seedB).($a->key === self::key($seedB) ? 'b' : ''), TenantStatus::Active, 'b', 'b', 'x');
                $name = preg_replace('/[^A-Za-z0-9]/', '', $file) ?: 'file';
                $path = $prefixes->storage($a, 'local').'/'.$name;

                self::assertNotSame($prefixes->cache($a), $prefixes->cache($b));
                self::assertFalse(str_starts_with($prefixes->cache($a), $prefixes->cache($b)));
                self::assertTrue($prefixes->owns($a, $path));
                self::assertFalse($prefixes->owns($b, $path));
            });
    }

    #[Requirement('NFR-TEN-001')]
    public function test_normalising_a_host_name_twice_changes_nothing(): void
    {
        $this->limitTo(PropertyRuns::count())->forAll(Generators::string())
            ->then(function (string $host): void {
                $once = HostName::normalise($host);
                if ($once !== null) {
                    self::assertSame($once, HostName::normalise($once));
                    self::assertSame(strtolower($once), $once);
                }
            });
    }
}
