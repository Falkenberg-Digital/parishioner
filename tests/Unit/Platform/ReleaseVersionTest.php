<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Release\ReleaseVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** ADR-0107 item 4: the application names its version from the release's VERSION file. */
#[CoversClass(ReleaseVersion::class)]
#[Requirement('NFR-OPS-011')]
final class ReleaseVersionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/release-version-'.bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        @unlink($this->root.'/VERSION');
        rmdir($this->root);
    }

    public function test_a_checkout_without_a_version_file_is_development(): void
    {
        self::assertSame('development', (new ReleaseVersion($this->root))->current());
    }

    /** @return iterable<string, array{string, string}> */
    public static function files(): iterable
    {
        yield 'a tagged commit' => ["1.0\n", '1.0'];
        yield 'a patch release' => ['1.0.2', '1.0.2'];
        yield 'commits after a tag' => [" 1.0+4.a1b2c3d \n", '1.0+4.a1b2c3d'];
        yield 'before the first tag' => ['0.0+812.a1b2c3d', '0.0+812.a1b2c3d'];
        yield 'a full commit hash' => ['2.1+1.'.str_repeat('f', 40), '2.1+1.'.str_repeat('f', 40)];
        yield 'a leading v' => ['v1.0', 'development'];
        yield 'one number' => ['1', 'development'];
        yield 'a leading zero' => ['01.0', 'development'];
        yield 'a short commit' => ['1.0+4.a1b2c3', 'development'];
        yield 'text after it' => ['1.0x', 'development'];
        yield 'markup' => ['<script>', 'development'];
    }

    #[DataProvider('files')]
    public function test_it_reads_only_a_well_formed_version(string $content, string $expected): void
    {
        file_put_contents($this->root.'/VERSION', $content);

        self::assertSame($expected, (new ReleaseVersion($this->root))->current());
    }
}
