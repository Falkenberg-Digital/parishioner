<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/**
 * S1, S3 and S4: the static analysis settings that make module contracts typed cannot be
 * weakened without this test failing.
 */
#[CoversNothing]
final class ConfigurationTest extends TestCase
{
    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    #[Requirement('NFR-MNT-003')]
    #[Requirement('NFR-MNT-012')]
    public function test_phpstan_runs_at_the_highest_level_with_strict_rules_and_no_baseline(): void
    {
        $neon = self::file('phpstan.neon');

        self::assertMatchesRegularExpression('/^\s+level: max$/m', $neon);
        self::assertStringContainsString('phpstan-strict-rules/rules.neon', $neon);
        self::assertStringContainsString('phpstan-disallowed-calls/extension.neon', $neon);
        self::assertStringNotContainsString('baseline.neon', $neon);
        self::assertStringNotContainsString('ignoreErrors', $neon);
        self::assertFileDoesNotExist(dirname(__DIR__, 2).'/phpstan-baseline.neon');
    }

    #[Requirement('NFR-MNT-003')]
    public function test_every_php_file_declares_strict_types(): void
    {
        $pint = json_decode(self::file('pint.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($pint);
        self::assertSame(['declare_strict_types' => true], $pint['rules'] ?? null);
    }

    #[Requirement('NFR-MNT-003')]
    public function test_typescript_is_checked_in_strict_mode(): void
    {
        self::assertMatchesRegularExpression('/^\s*"strict":\s*true/m', self::file('tsconfig.json'));
    }
}
