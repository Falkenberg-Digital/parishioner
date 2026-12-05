<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Release\ReleaseName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** ADR-0021 item 2: the health address names the release from its RELEASE file. */
#[CoversClass(ReleaseName::class)]
#[Requirement('NFR-OPS-011')]
final class ReleaseNameTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/release-name-'.bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        @unlink($this->root.'/RELEASE');
        rmdir($this->root);
    }

    public function test_a_checkout_without_a_release_file_is_development(): void
    {
        self::assertSame('development', (new ReleaseName($this->root))->current());
    }

    /** @return iterable<string, array{string, string}> */
    public static function files(): iterable
    {
        yield 'a release name' => ["20261205T160102Z-1a2b3c4\n", '20261205T160102Z-1a2b3c4'];
        yield 'a full commit hash' => [' 20261205T160102Z-'.str_repeat('a', 40).' ', '20261205T160102Z-'.str_repeat('a', 40)];
        yield 'text that is not a name' => ['<script>', 'development'];
        yield 'a name with text before it' => ['x20261205T160102Z-1a2b3c4', 'development'];
        yield 'a name with text after it' => ['20261205T160102Z-1a2b3c4x', 'development'];
        yield 'a short commit' => ['20261205T160102Z-1a2b3c', 'development'];
    }

    #[DataProvider('files')]
    public function test_it_reads_only_a_well_formed_name(string $content, string $expected): void
    {
        file_put_contents($this->root.'/RELEASE', $content);

        self::assertSame($expected, (new ReleaseName($this->root))->current());
    }
}
