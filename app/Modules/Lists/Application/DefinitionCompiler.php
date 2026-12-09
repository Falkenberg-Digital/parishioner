<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Lists\Contracts\FullText;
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
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\FactTest;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Turns a valid list definition into the booking query of Scheduling (ADR-0077 items 3, 4 and 8):
 * an attribute becomes one fact or several, a negative operator a "not", a local day or wall time
 * UTC instants, and the linkages the tree of the conditions. It holds no SQL.
 */
final readonly class DefinitionCompiler
{
    /** The attributes that name values a booking has one or several of, with the facts that hold them. */
    private const array MEMBERS = [
        'booking_kind' => [BookingFact::Kind],
        'status' => [BookingFact::Status],
        'weekday_of_start' => [BookingFact::Weekday],
        'organizer' => [BookingFact::Organizer],
        'contributors' => [BookingFact::Contributors],
        'involved_persons' => [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles],
        'assigned_role' => [BookingFact::Roles],
        'role_assignment' => [BookingFact::RoleHolders],
        'service_kind' => [BookingFact::Services],
        'service_responsible' => [BookingFact::ServiceResponsibles],
        'parishes' => [BookingFact::Parishes],
        'buildings' => [BookingFact::Buildings],
        'rooms' => [BookingFact::Rooms],
        'room_groups' => [BookingFact::RoomGroups],
        'room_approval_state' => [BookingFact::RoomApproval],
        'room_conflict' => [BookingFact::RoomConflicts],
        'equipment' => [BookingFact::Equipment],
        'equipment_approval_state' => [BookingFact::EquipmentApproval],
        'equipment_conflict' => [BookingFact::EquipmentConflicts],
        'rental_status' => [BookingFact::RentalStatus],
        'renter' => [BookingFact::Renter],
        'registration_person' => [BookingFact::RegistrationPerson],
        'blocked_reason' => [BookingFact::BlockReason],
        'document_type' => [BookingFact::DocumentTypes],
        'publication_areas' => [BookingFact::PublicationAreas],
        'print_channel' => [BookingFact::PrintChannels],
        'advertising_channel' => [BookingFact::AdvertisingChannels],
        'web_publication' => [BookingFact::WebPublication],
        'series' => [BookingFact::Series],
        'occurrence_position' => [BookingFact::SeriesPosition],
        'created_by' => [BookingFact::CreatedBy],
        'last_changed_by' => [BookingFact::LastChangedBy],
    ];

    private const array TEXTS = [
        'title' => [BookingFact::Title],
        'short_title' => [BookingFact::ShortTitle],
        'topic' => [BookingFact::Topic],
        'description' => [BookingFact::Description],
        'internal_remarks' => [BookingFact::InternalRemarks],
        // The stored text attributes a full-text query covers; the names of rooms and persons join them (ADR-0082 item 3).
        'full_text' => FullTextCondition::TEXTS,
    ];

    private const array INSTANTS = [
        'start' => BookingFact::Start,
        'end' => BookingFact::End,
        'created_at' => BookingFact::CreatedAt,
        'last_changed_at' => BookingFact::LastChangedAt,
        // The local day of the deadline, compared as a date (ADR-0104 item 3).
        'registration_deadline' => BookingFact::RegistrationDeadline,
    ];

    private const array FLAGS = [
        'internal_contact_only' => BookingFact::ContactInternalOnly,
        'notice_board' => BookingFact::NoticeBoard,
        'local_press' => BookingFact::LocalPress,
    ];

    /** The obstacle types of a recorded conflict behind each value of the enumeration Conflict state. */
    private const array CONFLICTS = ['soft' => ['soft'], 'hard' => ['taken', 'coupled'], 'tight_turnaround' => ['tight']];

    public function __construct(private LocalTime $time, private CalendarDays $days, private Accounts $accounts, private FullText $fullText) {}

    /** The persons of a booking an absence makes absent from it (ADR-0095 item 2). */
    public const array ASSIGNED = [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles];

    /**
     * @param  list<array{persons: list<int>, first: string, last: string}>  $absent  the absences the reader may read, joined by their days (ADR-0095 item 5)
     *
     * @throws InvalidArgumentException for an attribute or an operator the definition may not name
     */
    public function compile(ListDefinition $definition, array $absent = []): BookingQuery
    {
        $today = $this->time->today();
        $rows = [];
        $linkages = [];
        foreach ($definition->criteria as $criterion) {
            $rows[] = $criterion->attribute === 'assigned_person_absent' ? $this->absent($criterion, $absent) : $this->row($criterion, $today);
            $linkages[] = $criterion->linkage->value;
        }

        return new BookingQuery($definition->kinds, self::combined(LinkageGroups::tree($linkages), $rows));
    }

    /**
     * The facts that hold the values of an attribute; none for an attribute that is worked out from
     * several things, as the full text and the holiday of the start are.
     *
     * @return list<BookingFact>
     */
    public static function facts(string $attribute): array
    {
        return match (true) {
            $attribute === 'full_text' => [],
            $attribute === 'duration' => [BookingFact::Duration],
            isset(self::INSTANTS[$attribute]) => [self::INSTANTS[$attribute]],
            isset(self::FLAGS[$attribute]) => [self::FLAGS[$attribute]],
            default => self::MEMBERS[$attribute] ?? self::TEXTS[$attribute] ?? [],
        };
    }

    /**
     * One level of the order of a query (ADR-0080 items 3 and 4): by the stored value, by the
     * position in the set the platform declares, or by the ranking of names the caller hands in. A
     * booking records the account that created or changed it, so a ranking of persons becomes one
     * of their accounts.
     *
     * @param  array<string, list<int>>  $rankings  by attribute
     *
     * @throws InvalidArgumentException for an attribute bookings cannot be ordered by
     */
    public function order(ListSort $sort, array $rankings): BookingOrder
    {
        $attribute = $sort->attribute;
        $fact = self::facts($attribute)[0] ?? BookingFact::Duration;
        $ranking = match (PresentationRules::order($attribute)) {
            PresentationRules::BY_VALUE => null,
            PresentationRules::BY_DECLARATION => CriteriaValues::of($attribute) ?? [],
            PresentationRules::BY_NAME => $fact === BookingFact::CreatedBy || $fact === BookingFact::LastChangedBy ? $this->accountsInOrder($rankings[$attribute] ?? []) : $rankings[$attribute] ?? [],
            default => throw new InvalidArgumentException("Bookings cannot be ordered by {$attribute}."),
        };

        return new BookingOrder($fact, $sort->descending, $ranking);
    }

    /**
     * @param  list<int>  $persons
     * @return list<int>
     */
    private function accountsInOrder(array $persons): array
    {
        $accounts = [];
        foreach ($this->accounts->all() as $account) {
            $accounts[$account->personId][] = $account->id;
        }
        $ranked = [];
        foreach ($persons as $person) {
            $ranked = [...$ranked, ...$accounts[$person] ?? []];
        }

        return $ranked;
    }

    /** @param list<BookingCondition> $rows */
    private static function combined(mixed $node, array $rows): BookingCondition
    {
        if (is_int($node) && isset($rows[$node])) {
            return $rows[$node];
        }
        if (! is_array($node)) {
            return BookingCondition::all();
        }
        $parts = [self::combined($node[1] ?? null, $rows), self::combined($node[2] ?? null, $rows)];

        return ($node[0] ?? null) === LinkageGroups::OR ? BookingCondition::any(...$parts) : BookingCondition::all(...$parts);
    }

    /**
     * Whether one of the assigned persons of a booking is absent on one of its days: it starts
     * before the day after the last day of an absence and ends after the start of its first.
     *
     * @param  list<array{persons: list<int>, first: string, last: string}>  $absent
     */
    private function absent(ListCriterion $criterion, array $absent): BookingCondition
    {
        $any = BookingCondition::any(...array_map(fn (array $span): BookingCondition => BookingCondition::all(
            BookingCondition::any(...array_map(static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, FactTest::Is, $span['persons']), self::ASSIGNED)),
            BookingCondition::test(BookingFact::Start, FactTest::Before, [$this->time->utc($span['last'], 0, 1)]),
            BookingCondition::test(BookingFact::End, FactTest::After, [$this->time->utc($span['first'])]),
        ), $absent));

        return match ($criterion->operator) {
            Operator::IsTrue => $any,
            Operator::IsFalse => BookingCondition::not($any),
            default => throw self::refused($criterion),
        };
    }

    private function row(ListCriterion $criterion, string $today): BookingCondition
    {
        $name = $criterion->attribute;

        return match (true) {
            isset(self::MEMBERS[$name]) => $this->members($criterion, self::MEMBERS[$name]),
            isset(self::TEXTS[$name]) => $this->text($criterion, self::TEXTS[$name]),
            isset(self::INSTANTS[$name]) => $this->instant($criterion, self::INSTANTS[$name], $today),
            isset(self::FLAGS[$name]) => BookingCondition::test(self::FLAGS[$name], FactTest::Is, [$criterion->operator === Operator::IsTrue]),
            $name === 'duration' => self::duration($criterion),
            $name === 'start_date_holiday' => $this->holiday($criterion),
            default => throw new InvalidArgumentException("No booking has the attribute {$name}."),
        };
    }

    /** @param list<BookingFact> $facts */
    private function members(ListCriterion $criterion, array $facts): BookingCondition
    {
        $empty = static fn (): BookingCondition => BookingCondition::all(...array_map(
            static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, FactTest::IsEmpty, [], self::role($criterion, $fact)),
            $facts,
        ));

        return match ($criterion->operator) {
            Operator::IsOneOf, Operator::ContainsAnyOf => $this->oneHolds($criterion, $facts, $criterion->values),
            Operator::IsNoneOf, Operator::ContainsNoneOf => BookingCondition::not($this->oneHolds($criterion, $facts, $criterion->values)),
            Operator::ContainsAllOf => BookingCondition::all(...array_map(fn (int|string $value): BookingCondition => $this->oneHolds($criterion, $facts, [$value]), $criterion->values)),
            Operator::IsEmpty => $empty(),
            Operator::IsNotEmpty => BookingCondition::not($empty()),
            default => throw self::refused($criterion),
        };
    }

    /**
     * Whether one of the facts has one of the values.
     *
     * @param  list<BookingFact>  $facts
     * @param  list<int|string>  $values
     */
    private function oneHolds(ListCriterion $criterion, array $facts, array $values): BookingCondition
    {
        $parts = array_map(fn (BookingFact $fact): BookingCondition => $this->holds($criterion, $fact, $values), $facts);

        return count($parts) === 1 ? $parts[0] : BookingCondition::any(...$parts);
    }

    /**
     * Whether a fact has one of the values, which are translated where a booking stores another one.
     *
     * @param  list<int|string>  $values
     */
    private function holds(ListCriterion $criterion, BookingFact $fact, array $values): BookingCondition
    {
        $parts = [];
        if ($fact === BookingFact::RoomConflicts || $fact === BookingFact::EquipmentConflicts) {
            // A booking without an open recorded conflict has the state "none".
            if (in_array('none', $values, true)) {
                $parts[] = BookingCondition::test($fact, FactTest::IsEmpty);
            }
            // A resolved conflict is found by its own fact, whatever its obstacle was.
            if (in_array('resolved', $values, true)) {
                $parts[] = BookingCondition::not(BookingCondition::test($fact === BookingFact::RoomConflicts ? BookingFact::RoomConflictsResolved : BookingFact::EquipmentConflictsResolved, FactTest::IsEmpty));
            }
            $values = array_merge(...array_values(array_intersect_key(self::CONFLICTS, array_flip($values))));
        }
        if ($fact === BookingFact::CreatedBy || $fact === BookingFact::LastChangedBy) {
            $values = $this->accountsOf($values);
        }
        if ($values !== []) {
            $parts[] = BookingCondition::test($fact, FactTest::Is, $values, self::role($criterion, $fact));
        }

        return count($parts) === 1 ? $parts[0] : BookingCondition::any(...$parts);
    }

    private static function role(ListCriterion $criterion, BookingFact $fact): ?int
    {
        return $criterion->attribute === 'role_assignment' && $fact === BookingFact::RoleHolders ? $criterion->role : null;
    }

    /**
     * The accounts of persons: a booking records the account that created or changed it.
     *
     * @param  list<int|string>  $persons
     * @return list<int>
     */
    private function accountsOf(array $persons): array
    {
        $accounts = [];
        foreach ($this->accounts->all() as $account) {
            if (in_array($account->personId, $persons, true)) {
                $accounts[] = $account->id;
            }
        }

        return $accounts;
    }

    /** @param list<BookingFact> $facts */
    private function text(ListCriterion $criterion, array $facts): BookingCondition
    {
        $value = trim((string) ($criterion->values[0] ?? ''));
        $any = static fn (FactTest $test, string $text): BookingCondition => BookingCondition::any(...array_map(
            static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, $test, [$text]),
            $facts,
        ));
        $empty = BookingCondition::all(...array_map(static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, FactTest::IsEmpty), $facts));
        // A full text is found when each of its words begins a word of one of the texts or names (ADR-0082 item 3).
        $contains = $criterion->attribute === 'full_text'
            ? fn (): BookingCondition => $this->fullText->condition(DefinitionRules::words($value))
            : static fn (): BookingCondition => $any(FactTest::Contains, $value);

        return match ($criterion->operator) {
            Operator::Contains => $contains(),
            Operator::DoesNotContain => BookingCondition::not($contains()),
            Operator::Equals => $any(FactTest::Is, $value),
            Operator::DoesNotEqual => BookingCondition::not($any(FactTest::Is, $value)),
            Operator::StartsWith => $any(FactTest::StartsWith, $value),
            Operator::IsEmpty => $empty,
            Operator::IsNotEmpty => BookingCondition::not($empty),
            default => throw self::refused($criterion),
        };
    }

    private function instant(ListCriterion $criterion, BookingFact $fact, string $today): BookingCondition
    {
        // The first minute of the first value and the minute after the last one, as UTC instants.
        $first = fn (): string => $this->time->utc(self::span($criterion, 0, $today)[0]);
        $after = fn (int $value): string => $this->time->utc(self::span($criterion, $value, $today)[1], 1);

        return match ($criterion->operator) {
            Operator::On => BookingCondition::all(BookingCondition::test($fact, FactTest::From, [$first()]), BookingCondition::test($fact, FactTest::Before, [$after(0)])),
            Operator::Before => BookingCondition::test($fact, FactTest::Before, [$first()]),
            Operator::After => BookingCondition::test($fact, FactTest::From, [$after(0)]),
            Operator::Between => BookingCondition::all(BookingCondition::test($fact, FactTest::From, [$first()]), BookingCondition::test($fact, FactTest::Before, [$after(1)])),
            // Every booking has its instants but the registration deadline (ADR-0104 item 3).
            Operator::IsEmpty => $fact === BookingFact::RegistrationDeadline ? BookingCondition::test($fact, FactTest::IsEmpty) : BookingCondition::any(),
            Operator::IsNotEmpty => $fact === BookingFact::RegistrationDeadline ? BookingCondition::not(BookingCondition::test($fact, FactTest::IsEmpty)) : BookingCondition::all(),
            default => throw self::refused($criterion),
        };
    }

    /** @return array{string, string} */
    private static function span(ListCriterion $criterion, int $value, string $today): array
    {
        return DateValue::span($criterion->values[$value] ?? '', $today) ?? throw self::refused($criterion);
    }

    private static function duration(ListCriterion $criterion): BookingCondition
    {
        $minutes = static fn (int $value): int => (int) ($criterion->values[$value] ?? 0);

        return match ($criterion->operator) {
            Operator::Equals => BookingCondition::test(BookingFact::Duration, FactTest::Is, [$minutes(0)]),
            Operator::ShorterThan => BookingCondition::test(BookingFact::Duration, FactTest::Before, [$minutes(0)]),
            Operator::LongerThan => BookingCondition::test(BookingFact::Duration, FactTest::After, [$minutes(0)]),
            Operator::Between => BookingCondition::all(BookingCondition::test(BookingFact::Duration, FactTest::From, [$minutes(0)]), BookingCondition::test(BookingFact::Duration, FactTest::Before, [$minutes(1) + 1])),
            Operator::IsEmpty => BookingCondition::any(),
            Operator::IsNotEmpty => BookingCondition::all(),
            default => throw self::refused($criterion),
        };
    }

    /**
     * Whether the local day of the start is a public holiday, a school holiday, both or neither
     * (ADR-0077 item 8): the tenant's calendar day entries become ranges of instants on the start, an
     * entry of one parish for the bookings of that parish only.
     */
    private function holiday(ListCriterion $criterion): BookingCondition
    {
        if ($criterion->operator === Operator::IsEmpty || $criterion->operator === Operator::IsNotEmpty) {
            // Every start is one of the four.
            return $criterion->operator === Operator::IsEmpty ? BookingCondition::any() : BookingCondition::all();
        }
        $dates = [];
        foreach ($this->days->all() as $day) {
            $dates[$day->kind->value][$day->parish ?? 0][] = $day->day;
        }
        $public = $this->onOneOf($dates[CalendarDayKind::PublicHoliday->value] ?? []);
        $school = $this->onOneOf($dates[CalendarDayKind::SchoolHoliday->value] ?? []);
        $states = [];
        foreach (array_unique($criterion->values) as $value) {
            $states[] = match ($value) {
                'public_holiday' => BookingCondition::all($public, BookingCondition::not($school)),
                'school_holiday' => BookingCondition::all($school, BookingCondition::not($public)),
                'both' => BookingCondition::all($public, $school),
                'neither' => BookingCondition::not(BookingCondition::any($public, $school)),
                default => throw self::refused($criterion),
            };
        }

        return match ($criterion->operator) {
            Operator::IsOneOf => BookingCondition::any(...$states),
            Operator::IsNoneOf => BookingCondition::not(BookingCondition::any(...$states)),
            default => throw self::refused($criterion),
        };
    }

    /** @param array<int, list<string>> $dates local days by parish, 0 for the whole tenant */
    private function onOneOf(array $dates): BookingCondition
    {
        $parts = [];
        foreach ($dates as $parish => $days) {
            $ranges = [];
            foreach (self::runs($days) as [$from, $until]) {
                $ranges[] = BookingCondition::all(
                    BookingCondition::test(BookingFact::Start, FactTest::From, [$this->time->utc("{$from} 00:00")]),
                    BookingCondition::test(BookingFact::Start, FactTest::Before, [$this->time->utc("{$until} 00:00", 0, 1)]),
                );
            }
            $within = BookingCondition::any(...$ranges);
            $parts[] = $parish === 0 ? $within : BookingCondition::all(BookingCondition::test(BookingFact::Parishes, FactTest::Is, [$parish]), $within);
        }

        return BookingCondition::any(...$parts);
    }

    /**
     * Days as runs of consecutive days, so that school holidays of weeks are one range each.
     *
     * @param  list<string>  $days
     * @return list<array{string, string}>
     */
    private static function runs(array $days): array
    {
        $days = array_values(array_unique($days));
        sort($days);
        $runs = [];
        foreach ($days as $day) {
            $last = array_key_last($runs);
            if ($last !== null && (new DateTimeImmutable($runs[$last][1], new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d') === $day) {
                $runs[$last][1] = $day;
            } else {
                $runs[] = [$day, $day];
            }
        }

        return $runs;
    }

    private static function refused(ListCriterion $criterion): InvalidArgumentException
    {
        return new InvalidArgumentException("The criterion on {$criterion->attribute} cannot be evaluated with {$criterion->operator->value}.");
    }
}
