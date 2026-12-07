<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Lists\Application\AttributeValues;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ListCompiling;
use Tests\Support\Requirement;

/** The values of attributes as criteria name them, counted and read (ADR-0080 items 10 and 11). */
#[CoversClass(AttributeValues::class)]
#[CoversClass(ListTally::class)]
#[UsesClass(DefinitionCompiler::class)]
#[UsesClass(PresentationRules::class)]
#[UsesClass(ListColumn::class)]
#[UsesClass(BookingTally::class)]
#[UsesClass(BookingQuery::class)]
#[UsesClass(BookingCondition::class)]
#[UsesClass(BookingFact::class)]
#[UsesClass(AccountSummary::class)]
#[UsesClass(CalendarDay::class)]
final class AttributeValuesTest extends TestCase
{
    use ListCompiling;

    /** @var list<string> what the search was asked, as the names of the facts and the bookings */
    private array $asked = [];

    /**
     * A search that answers a tally and the values of each fact as given.
     *
     * @param  list<BookingTally>  $tally
     * @param  array<string, array<int, list<int|string>>>  $values  by the names of the facts asked together
     */
    private function search(array $tally = [], array $values = []): BookingSearch
    {
        $search = self::createStub(BookingSearch::class);
        $names = static fn (array $facts): string => implode('+', array_map(static fn (BookingFact $fact): string => $fact->value, $facts));
        $search->method('tally')->willReturnCallback(function (BookingQuery $query, array $facts, ?int $qualifier = null, array $merged = []) use ($tally, $names): array {
            $this->asked[] = 'tally '.$names($facts).($qualifier === null ? '' : " {$qualifier}").($merged === [] ? '' : ' merged '.implode(',', array_unique($merged)));

            return $tally;
        });
        $search->method('values')->willReturnCallback(function (array $bookings, array $facts, ?int $qualifier = null) use ($values, $names): array {
            $this->asked[] = 'values '.$names($facts).' of '.implode(',', $bookings).($qualifier === null ? '' : " {$qualifier}");

            return $values[$names($facts)] ?? [];
        });

        return $search;
    }

    private static function query(): BookingQuery
    {
        return new BookingQuery([BookingKind::Event], BookingCondition::all());
    }

    /**
     * @param  list<ListTally>  $tally
     * @return list<array{int|string|null, int, int}>
     */
    private static function lines(array $tally): array
    {
        return array_map(static fn (ListTally $line): array => [$line->value, $line->bookings, $line->days], $tally);
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-053')]
    public function test_a_column_is_counted_by_the_facts_that_hold_its_values(): void
    {
        $values = $this->values($this->search([new BookingTally(3, 4, 2), new BookingTally(null, 1, 1)]));

        self::assertSame([[3, 4, 2], [null, 1, 1]], self::lines($values->tally(self::query(), 'rooms')));
        $values->tally(self::query(), 'involved_persons');
        $values->tally(self::query(), 'start');
        $values->tally(self::query(), 'duration');
        $values->tally(self::query(), 'notice_board');
        $values->tally(self::query(), 'title');
        self::assertSame(['tally rooms', 'tally organizer+contributors+role_holders+service_responsibles', 'tally start', 'tally duration', 'tally notice_board', 'tally title'], $this->asked);
    }

    #[Requirement('FR-LST-052')]
    public function test_who_created_a_booking_is_counted_as_a_person(): void
    {
        $values = $this->values($this->search([new BookingTally(6, 3, 3), new BookingTally(5, 1, 1), new BookingTally(99, 1, 1), new BookingTally(null, 2, 1)]));

        // A booking stores an account; an account nobody holds any more is no person.
        self::assertSame([[22, 3, 3], [21, 1, 1], [0, 1, 1], [null, 2, 1]], self::lines($values->tally(self::query(), 'created_by')));
        self::assertSame([[22, 3, 3], [21, 1, 1], [0, 1, 1], [null, 2, 1]], self::lines($values->tally(self::query(), 'last_changed_by')));
    }

    #[Requirement('FR-LST-052')]
    public function test_conflicts_are_counted_by_their_states_and_a_booking_without_one_as_none(): void
    {
        $values = $this->values($this->search([new BookingTally(null, 5, 4), new BookingTally('hard', 2, 2), new BookingTally('soft', 1, 1)]));

        // The obstacles a booking stores count as the state a criterion names.
        self::assertSame([['none', 5, 4], ['hard', 2, 2], ['soft', 1, 1]], self::lines($values->tally(self::query(), 'room_conflict')));
        $values->tally(self::query(), 'equipment_conflict');
        self::assertSame(['tally room_conflicts merged hard,tight_turnaround,soft', 'tally equipment_conflicts merged hard,tight_turnaround,soft'], $this->asked);
    }

    #[Requirement('FR-LST-054')]
    #[Requirement('FR-LST-058')]
    public function test_what_is_no_column_or_shown_to_some_readers_only_is_not_counted(): void
    {
        $values = $this->values($this->search());
        foreach (['internal_remarks', 'full_text', 'start_date_holiday', 'nothing'] as $attribute) {
            try {
                $values->tally(self::query(), $attribute);
                self::fail("{$attribute} was counted.");
            } catch (InvalidArgumentException $refusal) {
                self::assertSame("Bookings are not counted by {$attribute}.", $refusal->getMessage());
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Requirement('FR-LST-017')]
    public function test_values_are_read_as_stored_or_translated_to_what_a_criterion_names(): void
    {
        $values = $this->values($this->search([], [
            'rooms' => [1 => [7, 8]],
            'created_by' => [1 => [6], 2 => [99]],
            'room_conflicts' => [1 => ['soft', 'coupled'], 2 => ['tight', 'soft'], 3 => ['soft'], 4 => ['taken']],
        ]));

        self::assertSame([1 => [7, 8]], $values->of('rooms', [1, 2]));
        // An account becomes its person; one nobody holds is nobody.
        self::assertSame([1 => [22], 2 => []], $values->of('created_by', [1, 2]));
        // The open conflicts name their states, the gravest first; a booking without one has the state "none".
        self::assertSame([1 => ['hard', 'soft'], 2 => ['tight_turnaround', 'soft'], 3 => ['soft'], 4 => ['hard'], 5 => ['none']], $values->of('room_conflict', [1, 2, 3, 4, 5]));
        self::assertSame([1 => ['none']], $values->of('equipment_conflict', [1]));
        self::assertSame(['values rooms of 1,2', 'values created_by of 1,2', 'values room_conflicts of 1,2,3,4,5', 'values equipment_conflicts of 1'], $this->asked);
    }

    #[Requirement('FR-LST-017')]
    public function test_the_holiday_of_a_start_is_worked_out_from_the_calendar_days_of_the_tenant_and_the_parish(): void
    {
        $search = $this->search([], [
            'start' => [1 => ['2026-12-25'], 2 => ['2026-12-25'], 3 => ['2026-12-28'], 4 => ['2026-12-29'], 5 => ['2026-12-28']],
            'parishes' => [2 => [4], 3 => [4, 9], 5 => [8]],
        ]);
        $values = $this->values($search, [
            ['public_holiday', '2026-12-25', null],
            ['school_holiday', '2026-12-25', 4],
            ['school_holiday', '2026-12-28', 9],
            ['public_holiday', '2026-12-30', null],
        ]);

        // An entry of one parish counts for the bookings of that parish only.
        self::assertSame(
            [1 => ['public_holiday'], 2 => ['both'], 3 => ['school_holiday'], 4 => ['neither'], 5 => ['neither'], 6 => ['neither']],
            $values->of('start_date_holiday', [1, 2, 3, 4, 5, 6]),
        );
        self::assertSame(['values start of 1,2,3,4,5,6', 'values parishes of 1,2,3,4,5,6'], $this->asked);
    }

    public function test_an_attribute_without_values_is_refused(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Bookings have no values of full_text.'));
        $this->values($this->search())->of('full_text', [1]);
    }

    public function test_the_columns_that_are_not_counted_are_columns(): void
    {
        self::assertSame([], array_diff(ListColumn::UNCOUNTED, PresentationRules::columns()));
    }
}
