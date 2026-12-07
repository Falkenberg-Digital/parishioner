<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Domain\SavedListRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The name and the short description of a saved list (ADR-0079 item 1). */
#[CoversClass(SavedListRules::class)]
final class SavedListRulesTest extends TestCase
{
    #[Requirement('FR-LST-024')]
    public function test_a_name_is_trimmed_and_has_one_to_a_hundred_characters(): void
    {
        self::assertSame('Advent Lieder', SavedListRules::name("  Advent \t\n Lieder "));
        self::assertNull(SavedListRules::name(" \t "));
        self::assertSame(100, mb_strlen((string) SavedListRules::name(str_repeat('ä', 100))));
        self::assertNull(SavedListRules::name(str_repeat('ä', 101)));
    }

    #[Requirement('FR-LST-026')]
    public function test_a_description_is_optional_plain_and_short(): void
    {
        self::assertNull(SavedListRules::description(null));
        self::assertNull(SavedListRules::description('  '));
        self::assertSame('Für den Chor', SavedListRules::description(" Für  den\nChor "));
        self::assertSame(200, mb_strlen((string) SavedListRules::description(str_repeat('ö', 200))));
        self::assertFalse(SavedListRules::description(str_repeat('ö', 201)));
    }

    #[Requirement('FR-LST-024')]
    public function test_a_name_is_taken_without_regard_to_case(): void
    {
        self::assertTrue(SavedListRules::taken('ÄLTESTE', ['Neu', 'Älteste']));
        self::assertFalse(SavedListRules::taken('Ältest', ['Neu', 'Älteste']));
        self::assertFalse(SavedListRules::taken('Neu', []));
    }

    #[Requirement('FR-LST-035')]
    #[Requirement('FR-SRC-009')]
    public function test_a_free_name_gets_the_first_free_number(): void
    {
        self::assertSame('Advent', SavedListRules::free(' Advent ', 'List', ['Ostern']));
        self::assertSame('Advent 2', SavedListRules::free('Advent', 'List', ['advent']));
        self::assertSame('Advent 4', SavedListRules::free('Advent', 'List', ['Advent', 'ADVENT 2', 'Advent 3', 'Advent 5']));
        self::assertSame('List', SavedListRules::free('  ', 'List', []));
        self::assertSame('List 2', SavedListRules::free('', 'List', ['list']));
        // A long name leaves room for its number.
        $long = SavedListRules::free(str_repeat('a', 300), 'List', [str_repeat('a', 94)]);
        self::assertSame(str_repeat('a', 94).' 2', $long);
        self::assertNotNull(SavedListRules::name($long));
    }
}
