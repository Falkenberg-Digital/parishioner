<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Files;
use Tooling\Json;
use Tooling\Result;
use Tooling\Translations;

/** Gates U7 to U9 and the generated catalogues. */
#[CoversClass(Translations::class)]
#[CoversClass(Files::class)]
#[CoversClass(Json::class)]
#[CoversClass(Result::class)]
#[Requirement('NFR-I18N-017')]
final class TranslationsTest extends TestCase
{
    use TemporaryProject;

    private const string CONFIG = "<?php return ['shipped' => ['en', 'de'], 'pseudo' => 'en_XA', 'regional' => ['de_CH' => 'de'], 'default_region' => 'CH'];";

    /**
     * @param  array<string, string>  $en
     * @param  array<string, string>  $de
     * @param  array<string, string>  $files
     */
    private function translations(array $en, array $de, array $files = []): Translations
    {
        $meta = array_map(static fn (): string => 'A note.', $en);

        return new Translations($this->project([
            'config/locales.php' => self::CONFIG,
            'lang/en.json' => (string) json_encode($en),
            'lang/de.json' => (string) json_encode($de),
            'lang/en.meta.json' => (string) json_encode($meta),
            ...$files,
        ]));
    }

    #[Requirement('NFR-I18N-017')]
    public function test_group_files_are_flattened_into_the_catalogue(): void
    {
        $translations = $this->translations(['a.b' => 'B'], ['a.b' => 'B'], [
            'lang/en/validation.php' => "<?php return ['required' => 'Required.', 'max' => ['string' => 'Too long.'], 'ignored' => 1];",
        ]);

        self::assertSame(['a.b' => 'B', 'validation.max.string' => 'Too long.', 'validation.required' => 'Required.'], $translations->catalogue('en'));
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>, list<string>}> */
    public static function catalogues(): iterable
    {
        yield 'complete' => [['a.x' => 'Hello :name'], ['a.x' => 'Hallo :name'], []];
        yield 'missing key' => [['a.x' => 'X', 'a.y' => 'Y'], ['a.x' => 'X'], ['de: missing a.y.']];
        yield 'extra key' => [['a.x' => 'X'], ['a.x' => 'X', 'a.z' => 'Z'], ['de: a.z does not exist in English.']];
        yield 'placeholder differs' => [['a.x' => 'Hi :name'], ['a.x' => 'Hallo :user'], ['de: a.x has placeholders [user], English has [name].']];
        yield 'placeholder case is ignored' => [['a.x' => 'Hi :Name'], ['a.x' => 'Hallo :name'], []];
        yield 'plural forms differ' => [['a.x' => 'one|many'], ['a.x' => 'eins'], ['de: a.x has 1 plural forms, English has 2.']];
    }

    /**
     * @param  array<string, string>  $en
     * @param  array<string, string>  $de
     * @param  list<string>  $violations
     */
    #[DataProvider('catalogues')]
    public function test_every_locale_is_complete(array $en, array $de, array $violations): void
    {
        self::assertSame($violations, $this->translations($en, $de)->completeness()->violations());
    }

    public function test_every_english_key_has_a_context_note(): void
    {
        $translations = $this->translations(['a.x' => 'X'], ['a.x' => 'X'], ['lang/en.meta.json' => '{"a.x": " ", "a.gone": "Old."}']);

        self::assertSame(['en.meta.json has no context note for a.x.', 'en.meta.json has a note for unknown key a.gone.'], $translations->completeness()->violations());
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, string>
     */
    private function reviewed(array $entry, string $english = 'Event', string $terminology = '{"Event": "Veranstaltung"}'): array
    {
        return [
            'lang/review/de.json' => (string) json_encode(['a.x' => $entry]),
            'lang/terminology/de.json' => $terminology,
            'english' => $english,
        ];
    }

    /** @return iterable<string, array{array<string, mixed>, ?string, list<string>}> */
    public static function reviews(): iterable
    {
        $hash = Translations::sourceHash('Event');
        yield 'reviewed and current' => [['state' => 'reviewed', 'by' => 'A', 'date' => '2026-12-01', 'source' => $hash], null, []];
        yield 'machine draft' => [['state' => 'machine', 'by' => 'Claude', 'date' => '2026-12-01', 'source' => $hash], null, []];
        yield 'reviewed but English changed' => [['state' => 'reviewed', 'by' => 'A', 'date' => '2026-12-01', 'source' => 'old'], null, ['review/de.json: a.x is marked reviewed, but the English text changed since.']];
        yield 'bad state' => [['state' => 'done', 'by' => 'A', 'date' => '2026-12-01'], null, ['review/de.json: a.x needs state (machine|reviewed), by and date.']];
        yield 'no date' => [['state' => 'machine', 'by' => 'A'], null, ['review/de.json: a.x needs state (machine|reviewed), by and date.']];
        yield 'young draft at release' => [['state' => 'machine', 'by' => 'A', 'date' => '2026-12-01', 'source' => $hash], '2026-12-31', []];
        yield 'old draft at release' => [['state' => 'machine', 'by' => 'A', 'date' => '2026-11-01', 'source' => $hash], '2026-12-05', ['de: a.x has been unreviewed for 34 days.']];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<string>  $violations
     */
    #[DataProvider('reviews')]
    public function test_review_state_is_recorded_per_entry(array $entry, ?string $release, array $violations): void
    {
        $files = $this->reviewed($entry);
        $translations = $this->translations(['a.x' => $files['english']], ['a.x' => 'Veranstaltung'], array_diff_key($files, ['english' => 1]));

        self::assertSame($violations, $translations->review(['Event', 'Roster'], $release, 30)->violations());
    }

    public function test_missing_and_unknown_review_entries_and_terms_fail(): void
    {
        $translations = $this->translations(['a.x' => 'One Event', 'a.y' => 'Y'], ['a.x' => 'Eine Veranstaltung', 'a.y' => 'Y'], [
            'lang/review/de.json' => '{"a.gone": {"state": "machine"}, "a.y": {"state": "machine", "by": "A", "date": "2026-12-01"}}',
        ]);

        self::assertSame([
            'review/de.json has no entry for a.x.',
            'review/de.json has an entry for unknown key a.gone.',
            "terminology/de.json has no fixed translation for the glossary term 'Event'.",
        ], $translations->review(['Event'])->violations());
    }

    public function test_glossary_terms_are_matched_as_whole_words(): void
    {
        self::assertSame(['Event', 'Room'], Translations::interfaceTerms(['Event', 'Room', 'Roster', 'Eve'], ['Two Events', 'room booking', 'Eventually']));
    }

    public function test_swiss_german_and_the_pseudo_locale_are_generated(): void
    {
        $generated = $this->translations(['a.x' => 'Close :name'], ['a.x' => 'Schließen :name'])->generated();

        self::assertSame(['a.x' => 'Schliessen :name'], $generated['lang/de_CH.json']);
        self::assertSame(['a.x' => Translations::pseudo('Close :name')], $generated['lang/en_XA.json']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function pseudoTexts(): iterable
    {
        yield 'plain' => ['Save', '⟦Sávé~~⟧'];
        yield 'placeholder kept' => ['Hi :name', '⟦Hí :name~~~~⟧'];
        yield 'plural kept' => ['one|many', '⟦óñé~~⟧|⟦máñý~~⟧'];
        yield 'ranges kept' => ['{0} none|[1,*] some', '⟦{0} ñóñé~~~~⟧|⟦[1,*] sómé~~~~⟧'];
    }

    #[DataProvider('pseudoTexts')]
    public function test_the_pseudo_locale_lengthens_and_marks_text(string $text, string $expected): void
    {
        self::assertSame($expected, Translations::pseudo($text));
    }

    /** @return iterable<string, array{string, list<array{int, string}>}> */
    public static function svelte(): iterable
    {
        yield 'only expressions' => ["<script>const a = 'Text';</script>\n<p>{t('a.x')}</p>", []];
        yield 'literal text' => ["<p>\n  Hello world\n</p>", [[2, 'Hello world']]];
        yield 'literal attribute' => ['<input placeholder="Your name" />', [[1, 'Your name']]];
        yield 'expression attribute' => ['<input placeholder={t(\'a.x\')} aria-label="{t(\'a.y\')}" />', []];
        yield 'greater-than inside an attribute' => ['<div class="a" data-x="b > c">{t(\'a.x\')}</div>', []];
        yield 'comment and style' => ["<!-- Some note -->\n<style>.a { content: 'x'; }</style>", []];
        yield 'nested braces and strings' => ["{#each items as item ({ id: item.id, label: '}' })}\n{/each}", []];
        yield 'single character is not text' => ['<span>×</span><span>|</span>', []];
    }

    /** @param list<array{int, string}> $expected */
    #[DataProvider('svelte')]
    public function test_literal_text_is_found_in_markup(string $source, array $expected): void
    {
        self::assertSame($expected, Translations::literalTexts($source));
    }

    #[Requirement('NFR-I18N-001')]
    public function test_used_keys_must_exist_and_markup_has_no_literals(): void
    {
        $translations = $this->translations(['a.x' => 'X'], ['a.x' => 'X'], [
            'resources/js/pages/P.svelte' => "<h1>{t('a.x')}</h1>\n<p>Literal</p>\n{t('a.missing')}",
            'app/X.php' => "<?php __('a.x'); trans_choice('a.other', 2);",
        ]);

        $result = $translations->literals(['resources/js/pages/P.svelte'], ['resources/js/pages/P.svelte', 'app/X.php']);

        self::assertSame([
            'resources/js/pages/P.svelte:2: literal text "Literal"; use t(\'…\').',
            'resources/js/pages/P.svelte: key a.missing does not exist in the English catalogue.',
            'app/X.php: key a.other does not exist in the English catalogue.',
        ], $result->violations());
        self::assertSame(4, $result->metrics()['key uses']);
    }
}
