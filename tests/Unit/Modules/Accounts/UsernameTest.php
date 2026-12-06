<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Domain\Username;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(Username::class)]
#[Requirement('FR-USR-004')]
final class UsernameTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function names(): iterable
    {
        yield 'plain' => ['anna', 'anna'];
        yield 'lower-cased and trimmed' => ['  Anna.Muster ', 'anna.muster'];
        yield 'digits, hyphen, underscore' => ['sakristan_2-baden', 'sakristan_2-baden'];
        yield 'three characters' => ['abc', 'abc'];
        yield 'two characters' => ['ab', null];
        yield '64 characters' => [str_repeat('a', 64), str_repeat('a', 64)];
        yield '65 characters' => [str_repeat('a', 65), null];
        yield 'an e-mail address' => ['anna@example.ch', null];
        yield 'a space inside' => ['anna muster', null];
        yield 'an umlaut' => ['jürg', null];
        yield 'leading punctuation' => ['.anna', null];
    }

    #[DataProvider('names')]
    public function test_a_username_is_3_to_64_lower_case_letters_digits_dots_hyphens_and_underscores(string $given, ?string $normalised): void
    {
        self::assertSame($normalised, Username::normalise($given));
    }
}
