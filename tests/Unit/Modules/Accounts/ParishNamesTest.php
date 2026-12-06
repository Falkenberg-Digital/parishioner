<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Domain\ParishNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(ParishNames::class)]
#[Requirement('FR-ADM-003')]
#[Requirement('NFR-SEC-026')]
final class ParishNamesTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function names(): iterable
    {
        yield 'plain' => ['Baden', 'Baden'];
        yield 'trimmed' => ['  Baden ', 'Baden'];
        yield 'runs of white space joined' => ["St. Martin\t \n Baden", 'St. Martin Baden'];
        yield 'umlauts kept' => ['Zürich-Höngg', 'Zürich-Höngg'];
        yield 'one character' => ['B', 'B'];
        yield 'empty' => ['', null];
        yield 'only spaces' => ['   ', null];
        yield '100 characters' => [str_repeat('ä', 100), str_repeat('ä', 100)];
        yield '101 characters' => [str_repeat('ä', 101), null];
        yield '100 characters after trimming' => [' '.str_repeat('a', 100).' ', str_repeat('a', 100)];
        yield 'not UTF-8' => ["Bad\xC3", null];
    }

    #[DataProvider('names')]
    public function test_a_name_is_trimmed_and_limited(string $given, ?string $expected): void
    {
        self::assertSame($expected, ParishNames::name($given));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function codes(): iterable
    {
        yield 'upper case' => ['BAD', 'BAD'];
        yield 'upper-cased and trimmed' => [' bad1 ', 'BAD1'];
        yield 'one character' => ['B', 'B'];
        yield 'ten characters' => ['ABCDEFGHIJ', 'ABCDEFGHIJ'];
        yield 'eleven characters' => ['ABCDEFGHIJK', null];
        yield 'empty' => ['', null];
        yield 'a hyphen' => ['BA-D', null];
        yield 'a space inside' => ['BA D', null];
        yield 'an umlaut' => ['ZÜR', null];
        yield 'a trailing letter after ten' => ['ABCDEFGHIJ1', null];
        yield 'a leading symbol' => ['.BAD', null];
    }

    #[DataProvider('codes')]
    public function test_a_short_code_is_letters_and_digits_in_upper_case(string $given, ?string $expected): void
    {
        self::assertSame($expected, ParishNames::shortCode($given));
    }

    public function test_the_limits_are_those_the_contract_states(): void
    {
        self::assertSame(Parishes::NAME_LENGTH, ParishNames::NAME_LENGTH);
        self::assertSame(Parishes::SHORT_CODE_LENGTH, ParishNames::SHORT_CODE_LENGTH);
    }
}
