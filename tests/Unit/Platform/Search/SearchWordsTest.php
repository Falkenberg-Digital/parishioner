<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Search;

use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchReader;
use App\Platform\Search\SearchWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The one rule a free text is matched by, and what a source is asked and answers (ADR-0082 items 3 and 4). */
#[CoversClass(SearchWords::class)]
#[CoversClass(SearchPage::class)]
#[CoversClass(SearchQuestion::class)]
#[CoversClass(SearchReader::class)]
#[CoversClass(SearchHit::class)]
final class SearchWordsTest extends TestCase
{
    #[Requirement('FR-SRC-024')]
    public function test_a_text_is_split_into_its_words_each_once(): void
    {
        self::assertSame(['Chor', 'Orgel', '2027'], SearchWords::of('  Chor, Orgel – Chor (2027) '));
        self::assertSame(['Müller', 'müller'], SearchWords::of('Müller müller'));
        self::assertSame([], SearchWords::of(' ,;– '));
        self::assertSame([], SearchWords::of(''));
    }

    public function test_no_more_words_than_the_limit_are_searched_for(): void
    {
        $words = SearchWords::of(implode(' ', array_map(static fn (int $number): string => "w{$number}", range(1, 12))));

        self::assertCount(SearchWords::LIMIT, $words);
        self::assertSame('w1', $words[0]);
        self::assertSame('w10', $words[9]);
    }

    /** @return iterable<string, array{list<string>, list<?string>, bool}> */
    public static function texts(): iterable
    {
        yield 'a word begins a word' => [['saal'], ['Grosser Saal'], true];
        yield 'a word begins the text' => [['gross'], ['Grosser Saal'], true];
        yield 'a word is a whole word' => [['saal'], ['Saal'], true];
        yield 'the middle of a word is no match' => [['aal'], ['Grosser Saal'], false];
        yield 'the end of a word is no match' => [['ser'], ['Grosser Saal'], false];
        yield 'case does not matter' => [['SAAL'], ['grosser saal'], true];
        yield 'nor does it for letters beyond ASCII' => [['ÜBUNG'], ['Die Übung'], true];
        yield 'a word begins after a sign' => [['martin'], ['St.Martin'], true];
        yield 'a word does not begin after a digit' => [['a'], ['2a'], false];
        yield 'a word does not begin after a letter beyond ASCII' => [['bung'], ['Übung'], false];
        yield 'every word must be found' => [['saal', 'chor'], ['Saal'], false];
        yield 'the words may be found in different texts' => [['saal', 'chor'], ['Saal', 'Chorprobe'], true];
        yield 'a missing text is skipped' => [['saal'], [null, 'Saal'], true];
        yield 'nothing is found in nothing' => [['saal'], [null], false];
        yield 'nothing is found without a text' => [['saal'], [], false];
        yield 'nothing is found without a word' => [[], ['Saal'], false];
        yield 'a sign of a pattern is a letter like any other' => [['a.c'], ['abc'], false];
        yield 'and is found as it is written' => [['c++'], ['C++ Kurs'], true];
        yield 'a slash in a word is found as it is written' => [['a/b'], ['a/b'], true];
    }

    /**
     * @param  list<string>  $words
     * @param  list<?string>  $texts
     */
    #[DataProvider('texts')]
    #[Requirement('FR-SRC-025')]
    public function test_every_word_must_begin_a_word_of_one_of_the_texts(array $words, array $texts, bool $found): void
    {
        self::assertSame($found, SearchWords::found($words, $texts));
    }

    #[Requirement('FR-SRC-029')]
    public function test_a_page_is_cut_from_all_hits_and_states_their_number(): void
    {
        $hits = array_map(static fn (int $id): SearchHit => new SearchHit('room', $id, "Room {$id}"), range(1, 5));

        $page = SearchPage::cut($hits, 1, 2);
        self::assertSame(5, $page->total);
        self::assertSame([2, 3], array_map(static fn (SearchHit $hit): int => $hit->id, $page->hits));

        self::assertSame([5], array_map(static fn (SearchHit $hit): int => $hit->id, SearchPage::cut($hits, 4, 2)->hits));
        self::assertSame([], SearchPage::cut($hits, 5, 2)->hits);
        self::assertSame([], SearchPage::cut($hits, 0, 0)->hits);
        self::assertSame([], SearchPage::cut($hits, 0, -1)->hits);
        self::assertSame([1], array_map(static fn (SearchHit $hit): int => $hit->id, SearchPage::cut($hits, -3, 1)->hits));
        self::assertSame(5, SearchPage::cut($hits, 9, 2)->total);
    }

    public function test_a_question_is_asked_again_with_other_filters(): void
    {
        $reader = new SearchReader(3, 4, true);
        $question = new SearchQuestion(['saal'], $reader, ['fk' => 'event']);

        $other = $question->filtered(['fp' => '2']);

        self::assertSame(['fp' => '2'], $other->filters);
        self::assertSame(['saal'], $other->words);
        self::assertSame($reader, $other->reader);
        self::assertSame(['fk' => 'event'], $question->filters);
        self::assertSame([], (new SearchQuestion(['saal'], $reader))->filters);
        self::assertSame([3, 4, true], [$reader->account, $reader->person, $reader->administers]);
    }

    public function test_a_hit_without_more_is_a_named_record_without_a_time(): void
    {
        $hit = new SearchHit('room', 7, 'Saal');

        self::assertSame(['room', 7, 'Saal', [], true, null, false, null], [$hit->type, $hit->id, $hit->name, $hit->details, $hit->named, $hit->start, $hit->ended, $hit->tag]);
    }
}
