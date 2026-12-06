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

/** Only the audit store names the trail's table, and it never updates or deletes (ADR-0035 item 4). */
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
    public function test_the_audit_store_only_inserts_and_reads(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4).'/'.self::OWNER);

        self::assertDoesNotMatchRegularExpression('/->(update|delete|truncate|upsert|updateOrInsert|increment|decrement)\(/', $source);
        self::assertStringContainsString('->insert(', $source);
    }
}
