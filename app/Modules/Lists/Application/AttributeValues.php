<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use InvalidArgumentException;

/**
 * The values bookings have for an attribute, as a criterion on it names them (ADR-0080 items 10
 * and 11): counted over a query for the micro statistic of a column, and read for some bookings for
 * the colour rule. Scheduling answers in what it stores; here an account becomes its person, the
 * obstacles of a conflict their states, and the day of a start its holiday.
 */
final readonly class AttributeValues
{
    private const array BY_ACCOUNT = ['created_by', 'last_changed_by'];

    private const array CONFLICTS = ['room_conflict', 'equipment_conflict'];

    /** The state of a conflict behind each obstacle type, from the gravest on. */
    private const array STATES = ['taken' => 'hard', 'coupled' => 'hard', 'tight' => 'tight_turnaround', 'soft' => 'soft'];

    public function __construct(private BookingSearch $search, private Accounts $accounts, private CalendarDays $days) {}

    /**
     * The bookings of a query by the values of a column, highest number of bookings first.
     *
     * @return list<ListTally>
     *
     * @throws InvalidArgumentException for an attribute that is no column or is not counted
     */
    public function tally(BookingQuery $query, string $attribute): array
    {
        $facts = DefinitionCompiler::facts($attribute);
        if ($facts === [] || ! in_array($attribute, PresentationRules::columns(), true) || in_array($attribute, ListColumn::UNCOUNTED, true)) {
            throw new InvalidArgumentException("Bookings are not counted by {$attribute}.");
        }
        $persons = in_array($attribute, self::BY_ACCOUNT, true) ? $this->persons() : null;

        if (in_array($attribute, self::CONFLICTS, true)) {
            // A booking counts for each state it has open conflicts of, and without one for the state "none".
            return array_map(
                static fn (BookingTally $line): ListTally => new ListTally($line->value ?? 'none', $line->bookings, $line->days),
                $this->search->tally($query, $facts, null, self::STATES),
            );
        }

        return array_map(
            static fn (BookingTally $line): ListTally => new ListTally($persons === null || $line->value === null ? $line->value : $persons[$line->value] ?? 0, $line->bookings, $line->days),
            $this->search->tally($query, $facts),
        );
    }

    /**
     * The values of an attribute for some bookings.
     *
     * @param  list<int>  $bookings
     * @return array<int, list<int|string>> by booking; a booking without a value is not named
     *
     * @throws InvalidArgumentException for an attribute bookings have no values of
     */
    public function of(string $attribute, array $bookings): array
    {
        if ($attribute === 'start_date_holiday') {
            return $this->holidays($bookings);
        }
        $facts = DefinitionCompiler::facts($attribute);
        if ($facts === []) {
            throw new InvalidArgumentException("Bookings have no values of {$attribute}.");
        }
        $stored = $this->search->values($bookings, $facts);
        if (in_array($attribute, self::CONFLICTS, true)) {
            return self::states($bookings, $stored);
        }
        if (! in_array($attribute, self::BY_ACCOUNT, true)) {
            return $stored;
        }
        $persons = $this->persons();

        return array_map(static fn (array $accounts): array => array_values(array_intersect_key($persons, array_flip($accounts))), $stored);
    }

    /** @return array<int|string, int> the person of each account */
    private function persons(): array
    {
        $persons = [];
        foreach ($this->accounts->all() as $account) {
            $persons[$account->id] = $account->personId;
        }

        return $persons;
    }

    /**
     * The states of the open conflicts of each booking, the gravest first, or none.
     *
     * @param  list<int>  $bookings
     * @param  array<int, list<int|string>>  $obstacles
     * @return array<int, list<string>>
     */
    private static function states(array $bookings, array $obstacles): array
    {
        $states = [];
        foreach ($bookings as $booking) {
            $found = array_intersect_key(self::STATES, array_flip($obstacles[$booking] ?? []));
            $states[$booking] = $found === [] ? ['none'] : array_values(array_unique($found));
        }

        return $states;
    }

    /**
     * Whether the local day of each start is a public holiday, a school holiday, both or neither
     * (ADR-0077 item 8); a day entry of one parish counts for the bookings of that parish only.
     *
     * @param  list<int>  $bookings
     * @return array<int, list<string>>
     */
    private function holidays(array $bookings): array
    {
        $starts = $this->search->values($bookings, [BookingFact::Start]);
        $parishes = $this->search->values($bookings, [BookingFact::Parishes]);
        $entries = [];
        foreach ($this->days->all() as $day) {
            $entries[$day->day][] = [$day->kind, $day->parish];
        }
        $kinds = [];
        foreach ($bookings as $booking) {
            $found = [];
            foreach ($entries[$starts[$booking][0] ?? ''] ?? [] as [$kind, $parish]) {
                if ($parish === null || in_array($parish, $parishes[$booking] ?? [], true)) {
                    $found[$kind->value] = true;
                }
            }
            $public = isset($found[CalendarDayKind::PublicHoliday->value]);
            $school = isset($found[CalendarDayKind::SchoolHoliday->value]);
            $kinds[$booking] = [match (true) {
                $public && $school => 'both',
                $public => 'public_holiday',
                $school => 'school_holiday',
                default => 'neither',
            }];
        }

        return $kinds;
    }
}
