<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Lists\Contracts\FullText;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Localisation\Regional;
use App\Platform\Search\SearchFacet;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchPage;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchSource;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The bookings a quick search finds (FR-SRC-025 to FR-SRC-028, ADR-0082 items 3, 6 and 10): by the
 * one full-text rule, the bookings whose title holds every word first; among equals those that have
 * not ended by start, the earliest first, then those that have ended, the latest first. Every
 * signed-in reader sees every booking, as on the booking list.
 */
final readonly class BookingSource implements SearchSource
{
    public const string KIND = 'bookings';

    /** The filters by their names in the address. */
    public const string BY_KIND = 'fk';

    public const string BY_PERIOD = 'fw';

    public const string BY_PARISH = 'fp';

    public const string BY_ROOM = 'fr';

    public const string BY_PERSON = 'fn';

    /** The periods in the order they are offered: not ended and starting within 7 or 30 days, starting later, ended. */
    public const array PERIODS = ['week', 'month', 'later', 'past'];

    /** A filter offers at most this many values, the most frequent (ADR-0082 item 10). */
    public const int VALUES = 20;

    private const array PERSONS = [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles];

    private const string INSTANT = 'Y-m-d H:i:s';

    public function __construct(
        private BookingSearch $search,
        private Bookings $bookings,
        private FullText $fullText,
        private ResourceNames $resources,
        private Parishes $parishes,
        private People $people,
        private Clock $clock,
        private Regional $regional,
    ) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function find(SearchQuestion $question, int $offset, int $limit): SearchPage
    {
        if ($question->words === []) {
            return new SearchPage(0, []);
        }
        $today = $this->today();
        $found = $this->condition($question, $today);
        $titled = BookingCondition::all(...array_map(
            static fn (string $word): BookingCondition => BookingCondition::test(BookingFact::Title, FactTest::WordPrefix, [$word]),
            $question->words,
        ));
        $ended = self::period('past', $today);
        $kinds = self::kinds($question);
        // The order of ADR-0082 item 6 as four runs, each in the order of its start.
        $runs = [];
        foreach ([true, false] as $named) {
            foreach ([false, true] as $past) {
                $runs[] = [
                    new BookingQuery($kinds, BookingCondition::all(
                        $found,
                        $named ? $titled : BookingCondition::not($titled),
                        $past ? $ended : BookingCondition::not($ended),
                    ), [new BookingOrder(BookingFact::Start, $past)]),
                    $named,
                    $past,
                ];
            }
        }
        $total = 0;
        $hits = [];
        foreach ($runs as [$query, $named, $past]) {
            $count = $this->search->count($query);
            $from = max(0, $offset - $total);
            $room = $limit - count($hits);
            if ($room > 0 && $from < $count) {
                array_push($hits, ...$this->hits($this->search->page($query, $from, $room), $named, $past));
            }
            $total += $count;
        }

        return new SearchPage($total, $hits);
    }

    public function facets(SearchQuestion $question): array
    {
        if ($question->words === []) {
            return [];
        }
        $today = $this->today();
        $facets = [];
        // Each filter is counted among the hits the other chosen filters leave (ADR-0082 item 10).
        $among = fn (string $filter): BookingQuery => new BookingQuery(
            self::kinds($question->filtered(array_diff_key($question->filters, [self::BY_KIND => '', $filter => '']) + ($filter === self::BY_KIND ? [] : array_intersect_key($question->filters, [self::BY_KIND => ''])))),
            $this->condition($question->filtered(array_diff_key($question->filters, [$filter => ''])), $today),
        );

        $kinds = $among(self::BY_KIND);
        $facets[] = new SearchFacet(self::BY_KIND, self::lines($this->search->tally($kinds, [BookingFact::Kind]), []));

        $periods = [];
        $query = $among(self::BY_PERIOD);
        foreach (self::PERIODS as $period) {
            $count = $this->search->count(new BookingQuery($query->kinds, BookingCondition::all($query->condition, self::period($period, $today))));
            if ($count > 0) {
                $periods[] = ['value' => $period, 'label' => null, 'count' => $count];
            }
        }
        $facets[] = new SearchFacet(self::BY_PERIOD, $periods);

        $facets[] = new SearchFacet(self::BY_PARISH, self::lines(
            $this->search->tally($among(self::BY_PARISH), [BookingFact::Parishes]),
            array_column($this->parishes->all(), 'name', 'id'),
        ));
        $facets[] = new SearchFacet(self::BY_ROOM, self::lines(
            $this->search->tally($among(self::BY_ROOM), [BookingFact::Rooms]),
            array_column($this->resources->rooms(), 'name', 'id'),
        ));
        $persons = $this->search->tally($among(self::BY_PERSON), self::PERSONS);
        $names = [];
        foreach ($this->people->names(array_values(array_filter(array_map(static fn (BookingTally $line): int|string|null => $line->value, $persons), is_int(...)))) as $id => $name) {
            $names[$id] = $name->display();
        }
        $facets[] = new SearchFacet(self::BY_PERSON, self::lines($persons, $names));

        return $facets;
    }

    /**
     * The lines of a tally as the values of a filter: those with a value the reader can be shown,
     * the most frequent first, at most `VALUES`.
     *
     * @param  list<BookingTally>  $tally  highest number of bookings first
     * @param  array<int|string, string>  $names  by value; empty for values the page names itself
     * @return list<array{value: string, label: ?string, count: int}>
     */
    private static function lines(array $tally, array $names): array
    {
        $lines = [];
        foreach ($tally as $line) {
            if ($line->value === null || ($names !== [] && ! isset($names[$line->value]))) {
                continue;
            }
            $lines[] = ['value' => (string) $line->value, 'label' => $names[$line->value] ?? null, 'count' => $line->bookings];
        }

        return array_slice($lines, 0, self::VALUES);
    }

    /** What the words and the chosen filters, but the one by kind, ask of a booking. */
    private function condition(SearchQuestion $question, string $today): BookingCondition
    {
        $parts = [$this->fullText->condition($question->words)];
        $filters = $question->filters;
        if (isset($filters[self::BY_PERIOD])) {
            $parts[] = in_array($filters[self::BY_PERIOD], self::PERIODS, true) ? self::period($filters[self::BY_PERIOD], $today) : BookingCondition::any();
        }
        foreach ([self::BY_PARISH => [BookingFact::Parishes], self::BY_ROOM => [BookingFact::Rooms], self::BY_PERSON => self::PERSONS] as $filter => $facts) {
            if (! isset($filters[$filter])) {
                continue;
            }
            $id = ctype_digit($filters[$filter]) ? (int) $filters[$filter] : 0;
            // What is no identifier finds nothing, as a record that does not exist does.
            $parts[] = BookingCondition::any(...array_map(static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, FactTest::Is, [$id]), $facts));
        }

        return BookingCondition::all(...$parts);
    }

    /**
     * The kinds a question covers: all three, or the one its filter names; an unknown kind finds nothing.
     *
     * @return list<BookingKind>
     */
    private static function kinds(SearchQuestion $question): array
    {
        if (! isset($question->filters[self::BY_KIND])) {
            return BookingKind::cases();
        }
        $kind = BookingKind::tryFrom($question->filters[self::BY_KIND]);

        return $kind === null ? [] : [$kind];
    }

    /** A period as a condition: a booking has ended when it ended before today began. */
    private static function period(string $period, string $today): BookingCondition
    {
        $ended = BookingCondition::test(BookingFact::End, FactTest::Before, [$today]);
        $within = static fn (int $days): BookingCondition => BookingCondition::test(BookingFact::Start, FactTest::Before, [self::later($today, $days)]);

        return match ($period) {
            'week' => BookingCondition::all(BookingCondition::not($ended), $within(7)),
            'month' => BookingCondition::all(BookingCondition::not($ended), $within(30)),
            'later' => BookingCondition::test(BookingFact::Start, FactTest::From, [self::later($today, 30)]),
            default => $ended,
        };
    }

    private static function later(string $instant, int $days): string
    {
        return (new DateTimeImmutable($instant, new DateTimeZone('UTC')))->modify("+{$days} days")->format(self::INSTANT);
    }

    /** The first moment of today in the tenant's time zone, as a UTC instant. */
    private function today(): string
    {
        $zone = new DateTimeZone($this->regional->current()->timeZone);

        return $this->clock->now()->setTimezone($zone)->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'))->format(self::INSTANT);
    }

    /**
     * @param  list<int>  $ids
     * @return list<SearchHit>
     */
    private function hits(array $ids, bool $named, bool $ended): array
    {
        $found = $this->bookings->some($ids);
        $rooms = array_column($this->resources->rooms(), null, 'id');
        $parishes = array_column($this->parishes->all(), null, 'id');
        $organizers = $this->people->names(array_values(array_unique(array_filter(array_map(static fn (Booking $booking): ?int => $booking->organizer, $found), is_int(...)))));

        return array_map(static function (Booking $booking) use ($rooms, $parishes, $organizers, $named, $ended): SearchHit {
            $details = [
                ...array_map(static fn (RoomSummary $room): string => $room->name, array_values(array_intersect_key($rooms, array_flip($booking->rooms)))),
                ...($booking->organizer !== null && isset($organizers[$booking->organizer]) && ! $booking->contactInternalOnly ? [$organizers[$booking->organizer]->display()] : []),
                ...array_map(static fn (ParishSummary $parish): string => $parish->name, array_values(array_intersect_key($parishes, array_flip($booking->parishes)))),
            ];

            return new SearchHit('booking', $booking->id, $booking->title, $details, $named, $booking->startsAt->getTimestamp(), $ended, $booking->kind->value);
        }, $found);
    }
}
