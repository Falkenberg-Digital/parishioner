<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Localisation;

use App\Platform\Localisation\PersonNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(PersonNames::class)]
#[Requirement('NFR-I18N-005')]
final class PersonNamesTest extends TestCase
{
    public function test_a_name_is_written_given_name_first(): void
    {
        self::assertSame('Anna Zürcher', PersonNames::display('Anna', 'Zürcher'));
        self::assertSame('Zürcher', PersonNames::display('', 'Zürcher'));
    }

    /** @return iterable<string, array{string}> */
    public static function locales(): iterable
    {
        foreach (['de_CH', 'fr_CH', 'it_CH', 'en_CH'] as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('locales')]
    public function test_names_are_sorted_by_family_name_with_the_locales_collation(string $locale): void
    {
        $people = [['Paul', 'Zürcher'], ['Hans', 'Müller'], ['Eva', 'de Weck'], ['Luc', 'Bérard'], ['Ines', 'Berger'], ['Anna', 'Muller'], ['Ödön', 'Dubois'], ['Emil', 'Dubois'], ['Ana', 'Ñuñez']];

        $sorted = PersonNames::sort($people, static fn (array $person): array => $person, $locale);

        self::assertSame(
            ['Luc Bérard', 'Ines Berger', 'Eva de Weck', 'Emil Dubois', 'Ödön Dubois', 'Anna Muller', 'Hans Müller', 'Ana Ñuñez', 'Paul Zürcher'],
            array_map(static fn (array $person): string => PersonNames::display(...$person), $sorted),
        );
    }

    public function test_equal_names_keep_their_order(): void
    {
        $sorted = PersonNames::sort([[1, 'Anna', 'Muster'], [2, 'Anna', 'Muster'], [3, 'Anna', 'Meier']], static fn (array $row): array => [$row[1], $row[2]], 'de_CH');

        self::assertSame([3, 1, 2], array_column($sorted, 0));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function searches(): iterable
    {
        yield 'case' => ['Hans Müller', 'hANS', true];
        yield 'without the umlaut' => ['Hans Müller', 'muller', true];
        yield 'the umlaut written out' => ['Hans Müller', 'Mueller', true];
        yield 'the umlaut typed' => ['Hans Mueller', 'Müller', true];
        yield 'an accent' => ['Luc Bérard', 'berard', true];
        yield 'an accent typed' => ['Luc Berard', 'Bérard', true];
        yield 'a cedilla' => ['François Gaçon', 'francois gacon', true];
        yield 'a tilde' => ['Ana Ñuñez', 'nunez', true];
        yield 'composed and decomposed' => ["Zu\u{0308}rcher", 'zürcher', true];
        yield 'an empty query' => ['Anna Muster', '  ', true];
        yield 'another name' => ['Hans Müller', 'meier', false];
        yield 'another vowel' => ['Hans Müller', 'maller', false];
    }

    #[DataProvider('searches')]
    public function test_a_search_finds_a_name_that_differs_only_in_case_accents_or_umlaut_spelling(string $name, string $query, bool $found): void
    {
        self::assertSame($found, PersonNames::matches($name, $query));
    }

    public function test_the_fold_drops_marks_and_writes_umlauts_both_ways(): void
    {
        self::assertSame(['zurcher', 'zuercher'], PersonNames::folds('Zürcher'));
        self::assertSame(['strasse'], PersonNames::folds('Straße'));
        self::assertSame(['berard'], PersonNames::folds('BÉRARD'));
    }
}
