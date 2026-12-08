<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Application\MonitorScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The scope of an info monitor's token names exactly one saved list (ADR-0101 item 1). */
#[CoversClass(MonitorScope::class)]
final class MonitorScopeTest extends TestCase
{
    #[Requirement('FR-PUB-059')]
    public function test_the_scope_names_the_list_and_reads_back(): void
    {
        self::assertSame('list:42', MonitorScope::of(42));
        self::assertSame(42, MonitorScope::list(MonitorScope::of(42)));
    }

    /** @return iterable<string, array{string}> */
    public static function foreign(): iterable
    {
        yield 'empty' => [''];
        yield 'the prefix alone' => ['list:'];
        yield 'list zero' => ['list:0'];
        yield 'a leading zero' => ['list:042'];
        yield 'a negative id' => ['list:-4'];
        yield 'not a number' => ['list:abc'];
        yield 'two lists' => ['list:4,5'];
        yield 'a trailing line break' => ["list:4\n"];
        yield 'a space' => ['list: 4'];
        yield 'another scope' => ['person:4'];
        yield 'upper case' => ['LIST:4'];
        yield 'beyond an integer' => ['list:9999999999999999999'];
    }

    #[DataProvider('foreign')]
    #[Requirement('FR-PUB-059')]
    public function test_a_scope_that_names_no_single_list_opens_none(string $scope): void
    {
        self::assertNull(MonitorScope::list($scope));
    }
}
