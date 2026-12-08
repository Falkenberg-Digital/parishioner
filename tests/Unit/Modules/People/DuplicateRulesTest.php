<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\People;

use App\Modules\People\Domain\DuplicateRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(DuplicateRules::class)]
#[Requirement('FR-DIR-026')]
final class DuplicateRulesTest extends TestCase
{
    public function test_names_match_on_the_family_name_and_the_initial_without_case_accents_or_separators(): void
    {
        self::assertSame('mullerludi|a', DuplicateRules::nameKey('Müller-Lüdi', 'Anna'));
        self::assertSame(DuplicateRules::nameKey('Müller-Lüdi', 'Anna'), DuplicateRules::nameKey(' muller ludi ', 'andrea'));
        self::assertSame(DuplicateRules::nameKey("D'Amico", 'Élise'), DuplicateRules::nameKey('Damico', 'Emma'));
        self::assertNotSame(DuplicateRules::nameKey('Müller', 'Anna'), DuplicateRules::nameKey('Müller', 'Bruno'));
        self::assertNotSame(DuplicateRules::nameKey('Müller', 'Anna'), DuplicateRules::nameKey('Mueller', 'Anna'));
    }

    public function test_a_family_name_without_letters_matches_nothing(): void
    {
        self::assertSame('', DuplicateRules::nameKey(' - ', 'Anna'));
        self::assertSame('meier|', DuplicateRules::nameKey('Meier', '-'));
    }

    public function test_letters_keeps_letters_and_digits_only(): void
    {
        self::assertSame('zoe2', DuplicateRules::letters(" Zoë 2'! "));
        self::assertSame('', DuplicateRules::letters(''));
    }

    public function test_addresses_are_compared_trimmed_in_lower_case_each_once(): void
    {
        self::assertSame(['anna@example.ch', 'b@example.ch'], DuplicateRules::emailKeys([' Anna@Example.ch', 'anna@example.ch ', 'B@example.ch']));
        self::assertSame([], DuplicateRules::emailKeys([]));
    }
}
