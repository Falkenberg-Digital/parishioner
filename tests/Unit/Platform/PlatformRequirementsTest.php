<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Release\PlatformRequirements;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** ADR-0021 item 5.2: the probe compares a PHP with the release's PLATFORM.json. */
#[CoversClass(PlatformRequirements::class)]
#[Requirement('NFR-OPS-002')]
final class PlatformRequirementsTest extends TestCase
{
    public function test_it_reads_and_normalises_the_list(): void
    {
        $requirements = PlatformRequirements::fromJson('{"php": "8.4", "extensions": ["PDO_MySQL", "intl", "intl", "bcmath"]}');

        self::assertSame('8.4', $requirements->php);
        self::assertSame(['bcmath', 'intl', 'pdo_mysql'], $requirements->extensions);
    }

    public function test_a_matching_php_lacks_nothing(): void
    {
        $requirements = PlatformRequirements::fromJson('{"php": "8.4", "extensions": ["intl", "pdo_mysql"]}');

        self::assertSame([], $requirements->missing('8.4.27', ['Core', 'intl', 'PDO', 'pdo_mysql']));
        self::assertSame([], $requirements->missing('8.4', ['Intl', 'PDO_MySQL']));
    }

    public function test_it_names_a_different_minor_version_and_each_missing_extension(): void
    {
        $requirements = PlatformRequirements::fromJson('{"php": "8.4", "extensions": ["gd", "intl", "zip"]}');

        self::assertSame(['php 8.4 (running 8.3.9)', 'gd', 'zip'], $requirements->missing('8.3.9', ['intl']));
        self::assertSame(['php 8.4 (running 8.40.1)'], $requirements->missing('8.40.1', ['gd', 'intl', 'zip']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalid(): iterable
    {
        yield 'not json' => ['nope', '"php" as major.minor'];
        yield 'no php' => ['{"extensions": []}', '"php" as major.minor'];
        yield 'php not a string' => ['{"php": 8.4, "extensions": []}', '"php" as major.minor'];
        yield 'php with a patch version' => ['{"php": "8.4.1", "extensions": []}', '"php" as major.minor'];
        yield 'php with text around it' => ['{"php": "v8.4x", "extensions": []}', '"php" as major.minor'];
        yield 'no extensions' => ['{"php": "8.4"}', '"extensions" as a list'];
        yield 'extensions as a map' => ['{"php": "8.4", "extensions": {"a": "intl"}}', '"extensions" as a list'];
        yield 'an empty name' => ['{"php": "8.4", "extensions": [""]}', 'not a name'];
        yield 'a number as a name' => ['{"php": "8.4", "extensions": [5]}', 'not a name'];
    }

    #[DataProvider('invalid')]
    public function test_it_refuses_a_malformed_list(string $json, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        PlatformRequirements::fromJson($json);
    }
}
