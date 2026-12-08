<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Lists\Domain\DateValue;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\LinkageGroups;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ConditionText;
use Tests\Support\ListCompiling;
use Tests\Support\Requirement;

/** A list definition as the booking query of Scheduling (ADR-0077 items 3, 4 and 8). */
#[CoversClass(DefinitionCompiler::class)]
#[CoversClass(LocalTime::class)]
#[CoversClass(ListDefinition::class)]
#[CoversClass(ListCriterion::class)]
#[CoversClass(ListSort::class)]
#[UsesClass(ListColumn::class)]
#[UsesClass(CriteriaValues::class)]
#[UsesClass(PresentationRules::class)]
#[UsesClass(BookingOrder::class)]
#[UsesClass(DateValue::class)]
#[UsesClass(DefinitionRules::class)]
#[UsesClass(LinkageGroups::class)]
#[UsesClass(BookingCondition::class)]
#[UsesClass(BookingFact::class)]
#[UsesClass(BookingQuery::class)]
#[UsesClass(FactTest::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(AccountSummary::class)]
#[UsesClass(CalendarDay::class)]
#[UsesClass(FullTextCondition::class)]
final class DefinitionCompilerTest extends TestCase
{
    use ListCompiling;

    /**
     * @param  list<int|string>  $values
     * @param  list<array{string, string, ?int}>  $holidays
     */
    private function compiled(string $attribute, Operator $operator, array $values = [], ?int $role = null, array $holidays = []): string
    {
        $query = $this->compiler($holidays)->compile(new ListDefinition([BookingKind::Event], [new ListCriterion($attribute, $operator, $values, Linkage::And, $role)]));

        return ConditionText::of($query->condition);
    }

    /** @return iterable<string, array{string, Operator, list<int|string>, string}> */
    public static function rows(): iterable
    {
        yield 'one of the values of a booking' => ['status', Operator::IsOneOf, ['planned', 'confirmed'], 'status is planned|confirmed'];
        yield 'none of them' => ['status', Operator::IsNoneOf, ['cancelled'], 'not(status is cancelled)'];
        yield 'no value' => ['status', Operator::IsEmpty, [], 'all(status empty)'];
        yield 'a value' => ['renter', Operator::IsNotEmpty, [], 'not(all(renter empty))'];
        yield 'the kind' => ['booking_kind', Operator::IsOneOf, ['rental'], 'kind is rental'];
        yield 'the weekday' => ['weekday_of_start', Operator::IsOneOf, [6, 7], 'weekday is 6|7'];
        yield 'any of a set' => ['rooms', Operator::ContainsAnyOf, [3, 4], 'rooms is 3|4'];
        yield 'all of a set' => ['rooms', Operator::ContainsAllOf, [3, 4], 'all(rooms is 3, rooms is 4)'];
        yield 'none of a set' => ['equipment', Operator::ContainsNoneOf, [3], 'not(equipment is 3)'];
        yield 'an empty set' => ['parishes', Operator::IsEmpty, [], 'all(parishes empty)'];
        yield 'the organizer is one person' => ['organizer', Operator::ContainsAnyOf, [8, 9], 'organizer is 8|9'];
        yield 'buildings' => ['buildings', Operator::ContainsAnyOf, [2], 'buildings is 2'];
        yield 'room groups' => ['room_groups', Operator::ContainsAnyOf, [2], 'room_groups is 2'];
        yield 'publication areas' => ['publication_areas', Operator::ContainsAnyOf, [2], 'publication_areas is 2'];
        yield 'contributors' => ['contributors', Operator::ContainsAnyOf, [2], 'contributors is 2'];
        yield 'a role with an assignment' => ['assigned_role', Operator::IsOneOf, [2], 'roles is 2'];
        yield 'a kind of service' => ['service_kind', Operator::IsOneOf, [2], 'services is 2'];
        yield 'who is responsible for a service' => ['service_responsible', Operator::IsOneOf, [2], 'service_responsibles is 2'];
        yield 'approval of rooms' => ['room_approval_state', Operator::IsOneOf, ['approved'], 'room_approval is approved'];
        yield 'approval of equipment' => ['equipment_approval_state', Operator::IsOneOf, ['not_approved'], 'equipment_approval is not_approved'];
        yield 'rental status' => ['rental_status', Operator::IsOneOf, [2], 'rental_status is 2'];
        yield 'blocked reason' => ['blocked_reason', Operator::IsOneOf, [2], 'block_reason is 2'];
        yield 'document type' => ['document_type', Operator::IsOneOf, ['pdf'], 'document_types is pdf'];
        yield 'series' => ['series', Operator::IsOneOf, [2], 'series is 2'];
        yield 'position in a series' => ['occurrence_position', Operator::IsOneOf, ['first', 'none'], 'series_position is first|none'];

        yield 'involved in any way' => ['involved_persons', Operator::ContainsAnyOf, [8, 9], 'any(organizer is 8|9, contributors is 8|9, role_holders is 8|9, service_responsibles is 8|9)'];
        yield 'all involved' => ['involved_persons', Operator::ContainsAllOf, [8, 9], 'all(any(organizer is 8, contributors is 8, role_holders is 8, service_responsibles is 8), any(organizer is 9, contributors is 9, role_holders is 9, service_responsibles is 9))'];
        yield 'nobody involved' => ['involved_persons', Operator::IsEmpty, [], 'all(organizer empty, contributors empty, role_holders empty, service_responsibles empty)'];
        yield 'not involved' => ['involved_persons', Operator::ContainsNoneOf, [8], 'not(any(organizer is 8, contributors is 8, role_holders is 8, service_responsibles is 8))'];

        yield 'the persons become their accounts' => ['created_by', Operator::IsOneOf, [21, 22, 23], 'created_by is 5|6'];
        yield 'one account' => ['last_changed_by', Operator::IsNoneOf, [22], 'not(last_changed_by is 6)'];
        yield 'a person without an account created nothing' => ['created_by', Operator::IsOneOf, [23], 'any()'];
        yield 'and is excluded from nothing' => ['created_by', Operator::IsNoneOf, [23], 'not(any())'];

        yield 'a soft conflict' => ['room_conflict', Operator::IsOneOf, ['soft'], 'room_conflicts is soft'];
        yield 'a hard conflict is a taken or a coupled resource' => ['room_conflict', Operator::IsOneOf, ['hard', 'tight_turnaround'], 'room_conflicts is taken|coupled|tight'];
        yield 'no conflict' => ['equipment_conflict', Operator::IsOneOf, ['none'], 'equipment_conflicts empty'];
        yield 'no conflict or a soft one' => ['equipment_conflict', Operator::IsOneOf, ['soft', 'none'], 'any(equipment_conflicts empty, equipment_conflicts is soft)'];
        yield 'a resolved conflict' => ['room_conflict', Operator::IsOneOf, ['resolved'], 'not(room_conflicts_resolved empty)'];
        yield 'a resolved conflict on equipment or an open soft one' => ['equipment_conflict', Operator::IsOneOf, ['soft', 'resolved'], 'any(not(equipment_conflicts_resolved empty), equipment_conflicts is soft)'];
        yield 'any conflict' => ['room_conflict', Operator::IsNoneOf, ['none'], 'not(room_conflicts empty)'];

        yield 'a text contains' => ['title', Operator::Contains, [' Chor '], 'any(title contains Chor)'];
        yield 'a text does not contain' => ['topic', Operator::DoesNotContain, ['Chor'], 'not(any(topic contains Chor))'];
        yield 'a text equals' => ['short_title', Operator::Equals, ['Chor'], 'any(short_title is Chor)'];
        yield 'a text does not equal' => ['description', Operator::DoesNotEqual, ['Chor'], 'not(any(description is Chor))'];
        yield 'a text starts with' => ['internal_remarks', Operator::StartsWith, ['Chor'], 'any(internal_remarks starts_with Chor)'];
        yield 'a text is empty' => ['topic', Operator::IsEmpty, [], 'all(topic empty)'];
        yield 'a text is not empty' => ['topic', Operator::IsNotEmpty, [], 'not(all(topic empty))'];
        yield 'each word of a full text begins a word of one of the texts' => ['full_text', Operator::Contains, ['Chor, Orgel'], 'all(any(title word_prefix Chor, short_title word_prefix Chor, topic word_prefix Chor, description word_prefix Chor, internal_remarks word_prefix Chor), any(title word_prefix Orgel, short_title word_prefix Orgel, topic word_prefix Orgel, description word_prefix Orgel, internal_remarks word_prefix Orgel))'];
        yield 'a full text is not found' => ['full_text', Operator::DoesNotContain, ['Chor'], 'not(all(any(title word_prefix Chor, short_title word_prefix Chor, topic word_prefix Chor, description word_prefix Chor, internal_remarks word_prefix Chor)))'];

        // Europe/Zurich is one hour ahead of UTC in winter and two in summer.
        yield 'on a day' => ['start', Operator::On, ['2026-12-24'], 'all(start from 2026-12-23 23:00:00, start before 2026-12-24 23:00:00)'];
        yield 'on a minute' => ['start', Operator::On, ['2026-12-24T18:30'], 'all(start from 2026-12-24 17:30:00, start before 2026-12-24 17:31:00)'];
        yield 'before a day' => ['end', Operator::Before, ['2026-07-01'], 'end before 2026-06-30 22:00:00'];
        yield 'before a minute' => ['end', Operator::Before, ['2026-07-01T08:00'], 'end before 2026-07-01 06:00:00'];
        yield 'after a day' => ['created_at', Operator::After, ['2026-12-24'], 'created_at from 2026-12-24 23:00:00'];
        yield 'after a minute' => ['last_changed_at', Operator::After, ['2026-12-24T18:30'], 'last_changed_at from 2026-12-24 17:31:00'];
        yield 'between two days' => ['start', Operator::Between, ['2026-12-24', '2026-12-26'], 'all(start from 2026-12-23 23:00:00, start before 2026-12-26 23:00:00)'];
        yield 'from a minute to the end of a day' => ['start', Operator::Between, ['2026-12-24T18:30', '2026-12-24'], 'all(start from 2026-12-24 17:30:00, start before 2026-12-24 23:00:00)'];
        yield 'today' => ['start', Operator::On, ['today'], 'all(start from 2026-12-30 23:00:00, start before 2026-12-31 23:00:00)'];
        yield 'the next seven days' => ['start', Operator::Between, ['today', 'today+7'], 'all(start from 2026-12-30 23:00:00, start before 2027-01-07 23:00:00)'];
        yield 'the day the clocks go forward has 23 hours' => ['start', Operator::On, ['2027-03-28'], 'all(start from 2027-03-27 23:00:00, start before 2027-03-28 22:00:00)'];
        yield 'the day the clocks go back has 25' => ['start', Operator::On, ['2027-10-31'], 'all(start from 2027-10-30 22:00:00, start before 2027-10-31 23:00:00)'];
        yield 'every booking has a start' => ['start', Operator::IsEmpty, [], 'any()'];
        yield 'and so none lacks it' => ['start', Operator::IsNotEmpty, [], 'all()'];

        yield 'a duration' => ['duration', Operator::Equals, [90], 'duration is 90'];
        yield 'shorter' => ['duration', Operator::ShorterThan, [90], 'duration before 90'];
        yield 'longer' => ['duration', Operator::LongerThan, [90], 'duration after 90'];
        yield 'a range of durations includes its ends' => ['duration', Operator::Between, [60, 90], 'all(duration from 60, duration before 91)'];
        yield 'every booking has a duration' => ['duration', Operator::IsEmpty, [], 'any()'];
        yield 'none lacks a duration' => ['duration', Operator::IsNotEmpty, [], 'all()'];

        yield 'a flag is set' => ['notice_board', Operator::IsTrue, [], 'notice_board is true'];
        yield 'a flag is not set' => ['local_press', Operator::IsFalse, [], 'local_press is false'];
        yield 'the contact is internal' => ['internal_contact_only', Operator::IsTrue, [], 'contact_internal_only is true'];
    }

    /** @param list<int|string> $values */
    #[DataProvider('rows')]
    #[Requirement('FR-LST-002')]
    #[Requirement('FR-LST-011')]
    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-005')]
    #[Requirement('FR-SRC-023')]
    public function test_a_row_becomes_tests_of_the_facts_of_a_booking(string $attribute, Operator $operator, array $values, string $condition): void
    {
        self::assertSame($condition, $this->compiled($attribute, $operator, $values));
    }

    #[Requirement('FR-SRC-023')]
    public function test_an_assignment_is_limited_to_a_role_when_one_is_named(): void
    {
        self::assertSame('role_holders is 8', $this->compiled('role_assignment', Operator::ContainsAnyOf, [8]));
        self::assertSame('role_holders#3 is 8', $this->compiled('role_assignment', Operator::ContainsAnyOf, [8], 3));
        self::assertSame('all(role_holders#3 empty)', $this->compiled('role_assignment', Operator::IsEmpty, [], 3));
        // The role belongs to the assignment only.
        self::assertSame('any(organizer is 8, contributors is 8, role_holders is 8, service_responsibles is 8)', $this->compiled('involved_persons', Operator::ContainsAnyOf, [8], 3));
    }

    #[Requirement('FR-ABS-015')]
    #[Requirement('FR-SRC-023')]
    public function test_an_absent_assigned_person_is_one_of_the_persons_of_a_run_of_days_the_booking_touches(): void
    {
        $absent = [['persons' => [21, 30], 'first' => '2027-01-04', 'last' => '2027-01-05'], ['persons' => [31], 'first' => '2027-03-27', 'last' => '2027-03-28']];
        $criterion = static fn (Operator $operator): ListDefinition => new ListDefinition([BookingKind::Event], [new ListCriterion('assigned_person_absent', $operator)]);
        $persons = static fn (string $ids): string => "any(organizer is {$ids}, contributors is {$ids}, role_holders is {$ids}, service_responsibles is {$ids})";
        // The local days in Zurich, as instants: the start before the day after the last, the end after the first; across the change of the clocks too.
        $any = 'any(all('.$persons('21|30').', start before 2027-01-05 23:00:00, end after 2027-01-03 23:00:00), all('.$persons('31').', start before 2027-03-28 22:00:00, end after 2027-03-26 23:00:00))';

        self::assertSame($any, ConditionText::of($this->compiler()->compile($criterion(Operator::IsTrue), $absent)->condition));
        self::assertSame("not({$any})", ConditionText::of($this->compiler()->compile($criterion(Operator::IsFalse), $absent)->condition));
        // Without an absence the reader may read, nobody is absent.
        self::assertSame('any()', ConditionText::of($this->compiler()->compile($criterion(Operator::IsTrue))->condition));
    }

    #[Requirement('FR-SRC-023')]
    public function test_the_holidays_of_the_start_are_ranges_of_instants_and_an_entry_of_a_parish_counts_for_its_bookings(): void
    {
        $holidays = [
            ['public_holiday', '2026-12-26', null],
            ['public_holiday', '2026-12-25', null],
            ['public_holiday', '2026-12-25', null],
            ['public_holiday', '2027-01-06', 4],
            ['school_holiday', '2026-12-28', null],
            ['print_issue_date', '2026-12-29', null],
        ];
        $public = 'any(any(all(start from 2026-12-24 23:00:00, start before 2026-12-26 23:00:00)), all(parishes is 4, any(all(start from 2027-01-05 23:00:00, start before 2027-01-06 23:00:00))))';
        $school = 'any(any(all(start from 2026-12-27 23:00:00, start before 2026-12-28 23:00:00)))';

        self::assertSame("any(all({$public}, not({$school})))", $this->compiled('start_date_holiday', Operator::IsOneOf, ['public_holiday'], null, $holidays));
        self::assertSame("any(all({$school}, not({$public})))", $this->compiled('start_date_holiday', Operator::IsOneOf, ['school_holiday', 'school_holiday'], null, $holidays));
        self::assertSame("not(any(all({$public}, {$school}), not(any({$public}, {$school}))))", $this->compiled('start_date_holiday', Operator::IsNoneOf, ['both', 'neither'], null, $holidays));
        // Without any entry no day is a holiday.
        self::assertSame('any(not(any(any(), any())))', $this->compiled('start_date_holiday', Operator::IsOneOf, ['neither']));
        self::assertSame('any()', $this->compiled('start_date_holiday', Operator::IsEmpty, [], null, $holidays));
        self::assertSame('all()', $this->compiled('start_date_holiday', Operator::IsNotEmpty, [], null, $holidays));
    }

    #[Requirement('FR-LST-005')]
    #[Requirement('FR-LST-006')]
    #[Requirement('FR-LST-001')]
    public function test_the_linkages_make_the_tree_and_the_kinds_are_those_of_the_definition(): void
    {
        $row = static fn (string $status, Linkage $linkage): ListCriterion => new ListCriterion('status', Operator::IsOneOf, [$status], $linkage);
        $query = $this->compiler()->compile(new ListDefinition([BookingKind::Event, BookingKind::Rental], [
            $row('a', Linkage::Or),
            $row('b', Linkage::Or),
            $row('c', Linkage::PrioritisedAnd),
            $row('d', Linkage::And),
        ]));

        self::assertSame('all(any(status is a, all(status is b, status is c)), status is d)', ConditionText::of($query->condition));
        self::assertSame([BookingKind::Event, BookingKind::Rental], $query->kinds);
        self::assertSame([], $query->order);
        self::assertSame('all()', ConditionText::of($this->compiler()->compile(new ListDefinition([BookingKind::Event]))->condition));
        self::assertSame('any(status is a, status is b)', ConditionText::of($this->compiler()->compile(new ListDefinition([], [$row('a', Linkage::And), $row('b', Linkage::PrioritisedOr)]))->condition));
    }

    /** @return iterable<string, array{string, Operator, list<int|string>}> */
    public static function refused(): iterable
    {
        yield 'an attribute that waits' => ['has_image', Operator::IsTrue, []];
        yield 'an attribute nobody ships' => ['colour', Operator::Equals, ['red']];
        yield 'a set with an operator of a text' => ['rooms', Operator::Contains, ['a']];
        yield 'a text with an operator of a set' => ['title', Operator::IsOneOf, ['a']];
        yield 'an instant with an operator of a text' => ['start', Operator::Equals, ['2026-12-24']];
        yield 'an instant without a date' => ['start', Operator::On, ['soon']];
        yield 'an instant without a value' => ['start', Operator::Before, []];
        yield 'a range with one end' => ['start', Operator::Between, ['2026-12-24']];
        yield 'a duration with an operator of a set' => ['duration', Operator::IsOneOf, [60]];
        yield 'a holiday with an operator of a text' => ['start_date_holiday', Operator::Contains, ['both']];
        yield 'a holiday nobody knows' => ['start_date_holiday', Operator::IsOneOf, ['easter']];
    }

    /** @param list<int|string> $values */
    #[DataProvider('refused')]
    #[Requirement('FR-SRC-020')]
    public function test_what_a_valid_definition_cannot_name_is_refused(string $attribute, Operator $operator, array $values): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($attribute);

        $this->compiled($attribute, $operator, $values);
    }

    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-043')]
    public function test_a_sort_criterion_becomes_an_order_by_value_by_declaration_or_by_the_ranking_of_names(): void
    {
        $compiler = $this->compiler();
        $rankings = ['rooms' => [3, 1], 'organizer' => [22, 21], 'created_by' => [22, 99, 21], 'last_changed_by' => [21]];

        self::assertEquals(new BookingOrder(BookingFact::Start, true), $compiler->order(new ListSort('start', true), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Title), $compiler->order(new ListSort('title'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Duration), $compiler->order(new ListSort('duration'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::NoticeBoard, true), $compiler->order(new ListSort('notice_board', true), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::CreatedAt), $compiler->order(new ListSort('created_at'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Status, false, ['planned', 'confirmed', 'cancelled']), $compiler->order(new ListSort('status'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Kind, true, ['event', 'rental', 'blocked_period']), $compiler->order(new ListSort('booking_kind', true), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Rooms, true, [3, 1]), $compiler->order(new ListSort('rooms', true), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::Organizer, false, [22, 21]), $compiler->order(new ListSort('organizer'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::DocumentTypes, false, ['pdf', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp']), $compiler->order(new ListSort('document_type'), $rankings));
        // Without a ranking the level orders nothing.
        self::assertEquals(new BookingOrder(BookingFact::Parishes, false, []), $compiler->order(new ListSort('parishes'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::CreatedBy, false, []), $compiler->order(new ListSort('created_by'), []));
        // Person 21 holds account 5 and person 22 account 6; person 99 holds none.
        self::assertEquals(new BookingOrder(BookingFact::CreatedBy, false, [6, 5]), $compiler->order(new ListSort('created_by'), $rankings));
        self::assertEquals(new BookingOrder(BookingFact::LastChangedBy, true, [5]), $compiler->order(new ListSort('last_changed_by', true), $rankings));
    }

    public function test_bookings_are_not_ordered_by_what_has_no_single_value(): void
    {
        foreach (['involved_persons', 'role_assignment', 'weekday_of_start', 'room_conflict', 'equipment_conflict', 'occurrence_position', 'full_text', 'nothing'] as $attribute) {
            try {
                $this->compiler()->order(new ListSort($attribute), []);
                self::fail($attribute);
            } catch (InvalidArgumentException $refusal) {
                self::assertSame("Bookings cannot be ordered by {$attribute}.", $refusal->getMessage());
            }
        }
    }

    #[Requirement('FR-LST-052')]
    public function test_an_attribute_names_the_facts_that_hold_its_values(): void
    {
        $facts = static fn (string $attribute): array => array_map(static fn (BookingFact $fact): string => $fact->value, DefinitionCompiler::facts($attribute));

        self::assertSame(['rooms'], $facts('rooms'));
        self::assertSame(['organizer', 'contributors', 'role_holders', 'service_responsibles'], $facts('involved_persons'));
        self::assertSame(['title'], $facts('title'));
        self::assertSame(['end'], $facts('end'));
        self::assertSame(['local_press'], $facts('local_press'));
        self::assertSame(['duration'], $facts('duration'));
        // What is worked out from several things is held by no fact.
        self::assertSame([], $facts('full_text'));
        self::assertSame([], $facts('start_date_holiday'));
        self::assertSame([], $facts('nothing'));
    }

    #[Requirement('FR-LST-011')]
    public function test_the_local_day_is_that_of_the_tenant_and_a_skipped_minute_counts_as_the_one_after_the_gap(): void
    {
        // 23:30 UTC on 31 December is already the new year in Zurich.
        self::assertSame('2027-01-01', $this->localTime('2026-12-31 23:30:00')->today());
        self::assertSame('2026-12-31', $this->localTime('2026-12-31 22:59:00')->today());
        $time = $this->localTime();
        self::assertSame('2027-03-28 01:30:00', $time->utc('2027-03-28 02:30'));
        self::assertSame('2027-03-28 00:59:00', $time->utc('2027-03-28 01:59'));
        // The repeated hour counts as its second passing.
        self::assertSame('2027-10-31 01:30:00', $time->utc('2027-10-31 02:30'));
        self::assertSame('2027-03-28 22:00:00', $time->utc('2027-03-28 00:00', 0, 1));
        self::assertSame('2027-03-26 23:05:00', $time->utc('2027-03-28 00:00', 5, -1));
        self::assertSame('2027-03-27 22:55:00', $time->utc('2027-03-28 00:00', -5));
    }
}
