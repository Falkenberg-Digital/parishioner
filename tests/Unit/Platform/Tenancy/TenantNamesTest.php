<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\TenantNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(TenantNames::class)]
#[Requirement('NFR-TEN-012')]
final class TenantNamesTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function names(): iterable
    {
        yield 'kept as given' => ['Pastoralraum Baden', 'Pastoralraum Baden'];
        yield 'trimmed and joined' => ["  Pastoralraum \t\n Baden  ", 'Pastoralraum Baden'];
        yield 'empty' => ['', null];
        yield 'only white space' => [" \n ", null];
        yield 'one character' => ['A', 'A'];
        yield 'exactly the limit in characters, not bytes' => [str_repeat('é', 100), str_repeat('é', 100)];
        yield 'one over the limit' => [str_repeat('a', 101), null];
        yield 'not valid UTF-8' => ["Baden \xC3", null];
    }

    #[DataProvider('names')]
    public function test_a_name_is_trimmed_and_limited(string $given, ?string $stored): void
    {
        self::assertSame($stored, TenantNames::normalise($given));
    }

    public function test_the_limit_is_one_hundred_characters(): void
    {
        self::assertSame(100, TenantNames::LENGTH);
    }
}
