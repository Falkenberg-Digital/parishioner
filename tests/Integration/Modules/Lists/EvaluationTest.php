<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Application\AttributeValues;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\Definitions;
use App\Modules\Lists\Application\Evaluation;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Infrastructure\BookingSearchTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * A list definition evaluated against the bookings in the database (ADR-0077 items 8 to 10): the
 * path every reader of a list takes. It is 22 December 2026, 09:00 UTC, in Europe/Zurich.
 */
#[CoversClass(Evaluation::class)]
#[CoversClass(AttributeValues::class)]
#[CoversClass(ListTally::class)]
#[CoversClass(Definitions::class)]
#[CoversClass(DefinitionCompiler::class)]
#[CoversClass(LocalTime::class)]
#[CoversClass(BookingSearchTable::class)]
#[CoversClass(ListsServiceProvider::class)]
final class EvaluationTest extends TestCase
{
    use TenantDatabases;

    private ListEvaluation $evaluation;

    private ListDefinitions $definitions;

    private int $parish;

    private int $creator;

    private int $creatorPerson;

    /** Christmas Eve service, Thursday 24 December 2026, 23:30 local time; of the parish. */
    private int $service;

    /** Rehearsal on Christmas Day, 00:30 local time, which is still the 24th in UTC. */
    private int $rehearsal;

    /** A rental on Monday 28 December. */
    private int $rental;

    /** A concert on 15 January 2027. */
    private int $concert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-22 09:00:00 UTC')));
        $this->evaluation = $this->app->make(ListEvaluation::class);
        $this->definitions = $this->app->make(ListDefinitions::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $creator = AccountFactory::new()->create();
        [$this->creator, $this->creatorPerson] = [$creator->id, $creator->person_id];

        $this->service = $this->booking(['title' => 'Christnachtfeier', 'description' => 'Mit Chor und Orgel', 'starts_at' => '2026-12-24 22:30:00', 'ends_at' => '2026-12-24 23:30:00', 'status' => 'confirmed', 'created_by' => $this->creator]);
        $this->rehearsal = $this->booking(['title' => 'Probe', 'topic' => 'Orgelchoräle', 'internal_remarks' => 'Chorleiter fragen', 'starts_at' => '2026-12-24 23:30:00', 'ends_at' => '2026-12-25 01:00:00', 'status' => 'planned']);
        $this->rental = $this->booking(['kind' => 'rental', 'title' => 'Geburtstag im Saal', 'starts_at' => '2026-12-28 13:00:00', 'ends_at' => '2026-12-28 17:00:00']);
        $this->concert = $this->booking(['title' => 'Neujahrskonzert', 'short_title' => 'Orgel', 'starts_at' => '2027-01-15 18:00:00', 'ends_at' => '2027-01-15 19:30:00', 'status' => 'planned']);
        DB::table('booking_parishes')->insert(['booking_id' => $this->service, 'parish_id' => $parish]);

        $days = $this->app->make(CalendarDays::class);
        self::assertSame(2, $days->add(CalendarDayKind::PublicHoliday, '2026-12-25', '2026-12-26', 'Weihnachten', null, null, $this->creator));
        self::assertSame(7, $days->add(CalendarDayKind::SchoolHoliday, '2026-12-24', '2026-12-30', 'Weihnachtsferien', null, $parish, $this->creator));
    }

    /** @param array<string, mixed> $values */
    private function booking(array $values): int
    {
        return (int) DB::table('bookings')->insertGetId($values + ['kind' => 'event', 'created_by' => 999, 'created_at' => '2026-11-01 08:00:00', 'last_changed_by' => 999, 'last_changed_at' => '2026-11-01 08:00:00']);
    }

    /** @return list<int> */
    private function found(ListCriterion ...$criteria): array
    {
        $definition = new ListDefinition(BookingKind::cases(), array_values($criteria));
        $page = $this->evaluation->page($definition, 0, 50);
        // A count and the list behind it are one question.
        self::assertSame(count($page), $this->evaluation->count($definition));
        // The stored document asks the same.
        $read = $this->definitions->read($this->definitions->write($definition));
        self::assertNotNull($read);
        self::assertSame($page, $this->evaluation->page($read, 0, 50));

        return $page;
    }

    #[Requirement('FR-LST-001')]
    #[Requirement('FR-LST-002')]
    #[Requirement('FR-SRC-010')]
    public function test_a_definition_without_criteria_finds_every_booking_of_its_kinds(): void
    {
        self::assertSame([$this->service, $this->rehearsal, $this->rental, $this->concert], $this->found());
        self::assertSame([$this->rental], $this->evaluation->page(new ListDefinition([BookingKind::Rental]), 0, 50));
        self::assertSame(3, $this->evaluation->count(new ListDefinition([BookingKind::Event, BookingKind::BlockedPeriod])));
        self::assertSame([$this->rehearsal, $this->rental], $this->evaluation->page(new ListDefinition(BookingKind::cases()), 1, 2));
    }

    #[Requirement('FR-SRC-005')]
    public function test_the_full_text_finds_every_word_at_the_beginning_of_a_word_of_any_text(): void
    {
        $text = static fn (string $value, Operator $operator = Operator::Contains): ListCriterion => new ListCriterion('full_text', $operator, [$value]);

        self::assertSame([$this->service, $this->rehearsal, $this->concert], $this->found($text('orgel')));
        self::assertSame([$this->service, $this->rehearsal], $this->found($text('ORG chor')));
        self::assertSame([$this->rehearsal], $this->found($text('Chorleiter, Probe')));
        self::assertSame([], $this->found($text('leiter')));
        self::assertSame([$this->rental, $this->concert], $this->found($text('chor', Operator::DoesNotContain)));
    }

    #[Requirement('FR-LST-011')]
    public function test_days_are_the_local_days_of_the_tenant_and_relative_days_count_from_today(): void
    {
        $start = static fn (Operator $operator, string ...$values): ListCriterion => new ListCriterion('start', $operator, array_values($values));

        self::assertSame([$this->service], $this->found($start(Operator::On, '2026-12-24')));
        self::assertSame([$this->rehearsal], $this->found($start(Operator::On, '2026-12-25')));
        self::assertSame([$this->rehearsal], $this->found($start(Operator::On, '2026-12-25T00:30')));
        self::assertSame([$this->service], $this->found($start(Operator::Before, '2026-12-25')));
        self::assertSame([$this->rental, $this->concert], $this->found($start(Operator::After, '2026-12-25')));
        self::assertSame([$this->service, $this->rehearsal], $this->found($start(Operator::Between, 'today', 'today+3')));
        self::assertSame([$this->service, $this->rehearsal, $this->rental], $this->found($start(Operator::Between, 'today', 'today+6')));
        self::assertSame([$this->concert], $this->found($start(Operator::After, 'today+7')));
        self::assertSame([], $this->found($start(Operator::Before, 'today')));
    }

    #[Requirement('FR-SRC-023')]
    public function test_weekdays_and_holidays_are_those_of_the_local_start_day(): void
    {
        $weekday = static fn (int ...$days): ListCriterion => new ListCriterion('weekday_of_start', Operator::IsOneOf, array_values($days));
        $holiday = static fn (Operator $operator, string ...$values): ListCriterion => new ListCriterion('start_date_holiday', $operator, array_values($values));

        self::assertSame([$this->service], $this->found($weekday(4)));
        self::assertSame([$this->rehearsal, $this->concert], $this->found($weekday(5)));
        self::assertSame([$this->rental], $this->found($weekday(1, 2)));
        // Christmas Day is a public holiday for everyone; the school holidays are those of the parish,
        // and only the service belongs to it.
        self::assertSame([$this->rehearsal], $this->found($holiday(Operator::IsOneOf, 'public_holiday')));
        self::assertSame([$this->service], $this->found($holiday(Operator::IsOneOf, 'school_holiday')));
        self::assertSame([], $this->found($holiday(Operator::IsOneOf, 'both')));
        self::assertSame([$this->rental, $this->concert], $this->found($holiday(Operator::IsOneOf, 'neither')));
        self::assertSame([$this->service, $this->rehearsal], $this->found($holiday(Operator::IsNoneOf, 'neither')));
        DB::table('booking_parishes')->insert(['booking_id' => $this->rehearsal, 'parish_id' => $this->parish]);
        self::assertSame([$this->rehearsal], $this->found($holiday(Operator::IsOneOf, 'both')));
    }

    #[Requirement('FR-SRC-023')]
    public function test_who_created_a_booking_is_asked_by_person(): void
    {
        self::assertSame([$this->service], $this->found(new ListCriterion('created_by', Operator::IsOneOf, [$this->creatorPerson])));
        self::assertSame([$this->rehearsal, $this->rental, $this->concert], $this->found(new ListCriterion('created_by', Operator::IsNoneOf, [$this->creatorPerson])));
        self::assertSame([], $this->found(new ListCriterion('created_by', Operator::IsOneOf, [999_999])));
    }

    #[Requirement('FR-LST-029')]
    public function test_the_value_me_is_the_person_who_reads_the_list(): void
    {
        $other = AccountFactory::new()->create()->person_id;
        DB::table('bookings')->where('id', $this->concert)->update(['organizer_person_id' => $this->creatorPerson]);
        DB::table('booking_contributors')->insert(['booking_id' => $this->rehearsal, 'person_id' => $other]);
        $mine = new ListDefinition([BookingKind::Event], [new ListCriterion('involved_persons', Operator::ContainsAnyOf, [ListCriterion::READER])]);

        self::assertSame([], $this->definitions->problemsOfSaving($mine));
        self::assertSame([$this->concert], $this->evaluation->page($mine, 0, 50, new ListView($this->creatorPerson)));
        self::assertSame(1, $this->evaluation->count($mine, new ListView($this->creatorPerson)));
        self::assertSame([$this->rehearsal], $this->evaluation->page($mine, 0, 50, new ListView($other)));
        // Nobody reads: the value matches no booking, and the definition does not name a person.
        self::assertSame([], $this->evaluation->page($mine, 0, 50));
        self::assertSame(0, $this->evaluation->count($mine, new ListView(999_999)));
        self::assertStringContainsString('"values":["me"]', $this->definitions->write($mine));
        // Beside another person the reader is one of the set.
        $both = new ListDefinition([BookingKind::Event], [new ListCriterion('involved_persons', Operator::ContainsAnyOf, [ListCriterion::READER, $other])]);
        self::assertSame([$this->rehearsal, $this->concert], $this->evaluation->page($both, 0, 50, new ListView($this->creatorPerson)));
        // Who created a booking is asked by person, the reader included.
        $created = new ListDefinition(BookingKind::cases(), [new ListCriterion('created_by', Operator::IsOneOf, [ListCriterion::READER])]);
        self::assertSame([$this->service], $this->evaluation->page($created, 0, 50, new ListView($this->creatorPerson)));
    }

    #[Requirement('FR-LST-005')]
    #[Requirement('FR-LST-006')]
    #[Requirement('FR-LST-008')]
    public function test_linkages_combine_the_rows_and_a_booking_is_found_once(): void
    {
        $rental = new ListCriterion('booking_kind', Operator::IsOneOf, ['rental']);
        $planned = new ListCriterion('status', Operator::IsOneOf, ['planned'], Linkage::Or);
        $january = new ListCriterion('start', Operator::After, ['2026-12-31'], Linkage::PrioritisedAnd);
        $noBirthday = new ListCriterion('full_text', Operator::DoesNotContain, ['geburtstag'], Linkage::And);

        // (rental or (planned and in January)) and not a birthday.
        self::assertSame([$this->concert], $this->found($rental, $planned, $january, $noBirthday));
        self::assertSame([$this->rental, $this->concert], $this->found($rental, $planned, $january));
        // Without the priority group: ((rental or planned) and in January).
        self::assertSame([$this->concert], $this->found($rental, $planned, new ListCriterion('start', Operator::After, ['2026-12-31'])));
        // A booking that meets both sides of an "or" is found once.
        self::assertSame([$this->rehearsal, $this->concert], $this->found($planned, new ListCriterion('weekday_of_start', Operator::IsOneOf, [5], Linkage::Or)));
    }

    #[Requirement('FR-LST-046')]
    #[Requirement('FR-LST-047')]
    #[Requirement('FR-LST-048')]
    #[Requirement('FR-LST-049')]
    public function test_a_view_narrows_the_count_and_the_page_alike(): void
    {
        // It is 22 December 2026, 10:00 in Zurich.
        $old = $this->booking(['title' => 'Alte Orgelweihe', 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 18:00:00']);
        $earlier = $this->booking(['title' => 'Morgenlob', 'starts_at' => '2026-12-22 06:00:00', 'ends_at' => '2026-12-22 06:30:00']);
        DB::table('booking_parishes')->insert(['booking_id' => $old, 'parish_id' => $this->parish]);
        $all = new ListDefinition(BookingKind::cases());
        $found = function (ListView $view) use ($all): array {
            $page = $this->evaluation->page($all, 0, 50, $view);
            self::assertSame(count($page), $this->evaluation->count($all, $view));

            return $page;
        };

        self::assertSame([$old, $earlier, $this->service, $this->rehearsal, $this->rental, $this->concert], $found(new ListView));
        // What ended before today is left out; what ended earlier today is not.
        self::assertSame([$earlier, $this->service, $this->rehearsal, $this->rental, $this->concert], $found(new ListView(past: false)));
        self::assertSame([$old, $this->service, $this->rehearsal, $this->concert], $found(new ListView(text: 'orgel')));
        self::assertSame([$this->service, $this->rehearsal], $found(new ListView(text: 'chor orgel')));
        self::assertSame([$old, $this->service], $found(new ListView(parish: $this->parish)));
        self::assertSame([], $found(new ListView(parish: 999_999)));
        // The period is in local days: the rehearsal starts on the 25th in Zurich.
        self::assertSame([$this->rehearsal, $this->rental, $this->concert], $found(new ListView(from: '2026-12-25')));
        self::assertSame([$old, $earlier, $this->service], $found(new ListView(until: '2026-12-24')));
        self::assertSame([$this->rehearsal, $this->rental], $found(new ListView(from: '2026-12-25', until: '2026-12-28')));
        self::assertSame([$this->service], $found(new ListView(past: false, text: 'orgel', parish: $this->parish, from: '2026-12-01', until: '2026-12-31')));
        // The narrowing joins the whole definition, an "or" in it included.
        $either = new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::Contains, ['Probe']), new ListCriterion('title', Operator::Contains, ['Orgelweihe'], Linkage::Or)]);
        self::assertSame([$old, $this->rehearsal], $this->evaluation->page($either, 0, 50));
        self::assertSame([$this->rehearsal], $this->evaluation->page($either, 0, 50, new ListView(past: false)));
        self::assertSame(1, $this->evaluation->count($either, new ListView(past: false)));
    }

    #[Requirement('FR-CAL-005')]
    #[Requirement('FR-CAL-031')]
    #[Requirement('FR-CAL-064')]
    public function test_a_calendar_view_finds_what_occupies_its_period_and_leaves_out_cancelled_bookings_when_asked(): void
    {
        $cancelled = $this->booking(['title' => 'Abgesagte Probe', 'starts_at' => '2026-12-25 09:00:00', 'ends_at' => '2026-12-25 10:00:00', 'status' => 'cancelled']);
        // Ends at midnight in Zurich: it occupies the 25th and nothing of the 26th.
        $late = $this->booking(['title' => 'Nachtwache', 'starts_at' => '2026-12-25 21:00:00', 'ends_at' => '2026-12-25 23:00:00']);
        $all = new ListDefinition(BookingKind::cases());
        $found = function (ListView $view) use ($all): array {
            $page = $this->evaluation->page($all, 0, 50, $view);
            self::assertSame(count($page), $this->evaluation->count($all, $view));

            return $page;
        };

        // The service starts on the evening of the 24th in Zurich and ends after midnight; the rehearsal starts after midnight.
        self::assertSame([$this->service], $found(new ListView(occupied: ['2026-12-24', '2026-12-24'])));
        self::assertSame([$this->service, $this->rehearsal, $cancelled, $late], $found(new ListView(occupied: ['2026-12-25', '2026-12-25'])));
        self::assertSame([$this->service, $this->rehearsal, $late], $found(new ListView(occupied: ['2026-12-25', '2026-12-25'], cancelled: false)));
        self::assertSame([], $found(new ListView(occupied: ['2026-12-26', '2026-12-27'])));
        self::assertSame([$this->rental], $found(new ListView(occupied: ['2026-12-26', '2026-12-28'], cancelled: false)));
        // A booking without a status is no cancelled booking.
        self::assertSame([$this->rental, $this->concert], $found(new ListView(occupied: ['2026-12-28', '2027-01-31'], cancelled: false)));
    }

    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-015')]
    #[Requirement('FR-LST-043')]
    #[Requirement('NFR-PERF-013')]
    public function test_a_result_is_ordered_by_values_by_declared_sets_and_by_the_ranking_of_names(): void
    {
        $other = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        self::assertIsInt($other);
        DB::table('booking_parishes')->insert([['booking_id' => $this->concert, 'parish_id' => $other], ['booking_id' => $this->rental, 'parish_id' => $other], ['booking_id' => $this->rental, 'parish_id' => $this->parish]]);
        $all = static fn (ListSort ...$sort): ListDefinition => new ListDefinition(BookingKind::cases(), [], null, array_values($sort));
        $page = fn (ListDefinition $definition, ?ListView $view = null): array => $this->evaluation->page($definition, 0, 50, $view);

        // The order of the definition, each ending with the start.
        self::assertSame([$this->service, $this->rental, $this->concert, $this->rehearsal], $page($all(new ListSort('title'))));
        self::assertSame([$this->rehearsal, $this->concert, $this->rental, $this->service], $page($all(new ListSort('title', true))));
        // A fixed set in its declared order: planned before confirmed; a booking without a status last in both directions.
        self::assertSame([$this->rehearsal, $this->concert, $this->service, $this->rental], $page($all(new ListSort('status'))));
        self::assertSame([$this->service, $this->rehearsal, $this->concert, $this->rental], $page($all(new ListSort('status', true))));
        self::assertSame([$this->concert, $this->rehearsal, $this->service, $this->rental], $page($all(new ListSort('status'), new ListSort('start', true))));

        // The order of the view replaces it. Names are ranked by the caller: Baden before St. Martin.
        $byParish = new ListView(sort: [new ListSort('parishes')], rankings: ['parishes' => [$other, $this->parish]]);
        self::assertSame([$this->rental, $this->concert, $this->service, $this->rehearsal], $page($all(new ListSort('title')), $byParish));
        $down = new ListView(sort: [new ListSort('parishes', true)], rankings: ['parishes' => [$other, $this->parish]]);
        self::assertSame([$this->service, $this->rental, $this->concert, $this->rehearsal], $page($all(new ListSort('title')), $down));
        // The creator is ranked as a person and found as their account.
        $byCreator = new ListView(sort: [new ListSort('created_by'), new ListSort('title', true)], rankings: ['created_by' => [$this->creatorPerson]]);
        self::assertSame([$this->service, $this->rehearsal, $this->concert, $this->rental], $page($all(new ListSort('start')), $byCreator));
        // Without a ranking the names order nothing and the start decides.
        self::assertSame([$this->service, $this->rehearsal, $this->rental, $this->concert], $page($all(new ListSort('start')), new ListView(sort: [new ListSort('parishes')])));
        // Pages of an order by names do not overlap.
        self::assertSame([$this->rental, $this->concert], $this->evaluation->page($all(new ListSort('start')), 0, 2, $byParish));
        self::assertSame([$this->service, $this->rehearsal], $this->evaluation->page($all(new ListSort('start')), 2, 2, $byParish));

        $this->expectException(InvalidArgumentException::class);
        $page($all(new ListSort('start')), new ListView(sort: [new ListSort('role_assignment')]));
    }

    #[Requirement('FR-SRC-013')]
    #[Requirement('FR-SRC-020')]
    public function test_a_stored_definition_outlives_the_deactivation_of_its_entry_and_a_wrong_one_is_refused(): void
    {
        $catalog = $this->app->make(CriteriaCatalog::class);
        $status = array_values(array_filter($catalog->entries(), static fn ($entry): bool => $entry->name === 'status'))[0];
        $catalog->setActive($status->id, false);
        $definition = new ListDefinition([BookingKind::Event], [new ListCriterion('status', Operator::IsOneOf, ['confirmed'])]);

        self::assertSame([$this->service], $this->evaluation->page($definition, 0, 50));
        self::assertSame([], $this->definitions->problems($definition));
        // Saving refuses the row, and the default column of the same entry with it (ADR-0080 item 2).
        self::assertSame([[null, DefinitionFault::UnknownColumn], [0, DefinitionFault::UnknownAttribute]], array_map(static fn (DefinitionProblem $problem): array => [$problem->row, $problem->fault], $this->definitions->problemsOfSaving($definition)));
        self::assertSame([], $this->definitions->problemsOfSaving(new ListDefinition([BookingKind::Event], [], [new ListColumn('title')])));
        self::assertCount(1, $this->definitions->problemsOfSearching($definition));

        $this->expectException(InvalidArgumentException::class);
        $this->evaluation->count(new ListDefinition([BookingKind::Event], [new ListCriterion('has_image', Operator::IsTrue)]));
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-053')]
    #[Requirement('FR-LST-054')]
    #[Requirement('FR-LST-017')]
    public function test_a_statistic_counts_the_narrowed_result_and_values_are_read_as_criteria_name_them(): void
    {
        $everything = new ListDefinition(BookingKind::cases());
        $lines = static fn (array $tally): array => array_map(static fn (ListTally $line): array => [$line->value, $line->bookings, $line->days], $tally);

        // The service runs over midnight in Zurich and occupies two days.
        self::assertSame([['planned', 2, 2], [null, 1, 1], ['confirmed', 1, 2]], $lines($this->evaluation->statistic($everything, 'status')));
        self::assertSame([['confirmed', 1, 2], ['planned', 1, 1]], $lines($this->evaluation->statistic($everything, 'status', new ListView(until: '2026-12-25'))));
        // An account nobody holds is no person: the value 0.
        self::assertSame([[0, 3, 3], [$this->creatorPerson, 1, 2]], $lines($this->evaluation->statistic($everything, 'created_by')));
        self::assertContains(['2026-12-25', 1, 1], $lines($this->evaluation->statistic($everything, 'start')));

        $all = [$this->service, $this->rehearsal, $this->rental, $this->concert];
        self::assertSame([$this->service => [$this->creatorPerson]], array_filter($this->evaluation->values('created_by', $all)));
        // The school holidays are those of the parish; Christmas Day is a holiday for everybody.
        self::assertSame(
            [$this->service => ['school_holiday'], $this->rehearsal => ['public_holiday'], $this->rental => ['neither'], $this->concert => ['neither']],
            $this->evaluation->values('start_date_holiday', $all),
        );
        self::assertSame([$this->service => ['none']], $this->evaluation->values('room_conflict', [$this->service]));
        self::assertSame([$this->rental => [1]], $this->evaluation->values('weekday_of_start', [$this->rental]));
        $this->expectException(InvalidArgumentException::class);
        $this->evaluation->statistic($everything, 'internal_remarks');
    }
}
