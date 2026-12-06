<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Audit;

use App\Platform\Infrastructure\Audit\AuditTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\Requirement;

/** Only the audit store names the trail's table; it never updates, and it deletes only for the retention (ADR-0035 items 4 and 6). */
#[CoversClass(AuditTable::class)]
final class AuditTableOwnershipTest extends TestCase
{
    private const string OWNER = 'app/Platform/Infrastructure/Audit/AuditTable.php';

    private const string MIGRATION = 'database/migrations/tenant/2026_12_09_000001_create_audit_records_table.php';

    /** @return list<string> paths below the project root */
    private static function sources(): array
    {
        $root = dirname(__DIR__, 4);
        $paths = [];
        foreach (['app', 'database', 'routes', 'config', 'bootstrap'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                    $paths[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        return $paths;
    }

    #[Requirement('NFR-SEC-037')]
    public function test_no_code_but_the_audit_store_and_its_migration_names_the_table(): void
    {
        $root = dirname(__DIR__, 4);
        $naming = array_values(array_filter(
            self::sources(),
            static fn (string $path): bool => str_contains((string) file_get_contents("{$root}/{$path}"), AuditTable::TABLE),
        ));

        self::assertSame([self::OWNER, self::MIGRATION], $naming);
    }

    #[Requirement('NFR-SEC-037')]
    public function test_the_audit_store_inserts_reads_and_deletes_only_in_its_retention_method(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4).'/'.self::OWNER);

        self::assertDoesNotMatchRegularExpression('/->(update|truncate|upsert|updateOrInsert|increment|decrement|forceDelete)\(/', $source);
        self::assertStringContainsString('->insert(', $source);
        self::assertSame(1, substr_count($source, '->delete('));
        self::assertMatchesRegularExpression('/public function expire\(DateTimeImmutable \$before\): int\s*\{\s*return [^;]*->delete\(\);\s*\}/', $source);
    }

    #[Requirement('NFR-SEC-038')]
    public function test_only_the_retention_task_removes_records(): void
    {
        $root = dirname(__DIR__, 4);
        $expiring = array_values(array_filter(
            self::sources(),
            static fn (string $path): bool => str_contains((string) file_get_contents("{$root}/{$path}"), '->expire('),
        ));

        self::assertSame(['app/Platform/Infrastructure/Audit/AuditRetention.php'], $expiring);
    }
}
