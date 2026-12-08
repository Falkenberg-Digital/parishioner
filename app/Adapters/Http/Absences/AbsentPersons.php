<?php

declare(strict_types=1);

namespace App\Adapters\Http\Absences;

use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Platform\Localisation\Regional;
use Collator;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The assigned persons of bookings who are absent on one of their days, as one reader may know it
 * (FR-ABS-015, FR-ABS-016, FR-ABS-028, ADR-0095 items 2 to 4 and 6): derived when read, from the
 * absences the account may read.
 */
final readonly class AbsentPersons
{
    public function __construct(private Absences $absences, private Regional $regional) {}

    /**
     * Each absent assigned person once, by name, with the absence types that apply.
     *
     * @param  list<Booking>  $bookings
     * @param  array<int, bool>  $hidden  by booking: whether the reader may not see its organizer
     * @return array<int, list<array{id: int, name: string, types: list<string>}>> by booking, none for a booking without
     */
    public function of(array $bookings, int $account, array $hidden = []): array
    {
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $spans = [];
        foreach ($bookings as $booking) {
            $spans[$booking->id] = [self::day($booking->startsAt, $zone), self::day($booking->endsAt->modify('-1 minute'), $zone)];
            if ($spans[$booking->id][1] < $spans[$booking->id][0]) {
                $spans[$booking->id][1] = $spans[$booking->id][0];
            }
        }
        $groups = $spans === [] ? [] : array_map(static fn (StaffGroup $group): int => $group->id, $this->absences->groups($account));
        if ($groups === []) {
            return [];
        }
        $byPerson = [];
        foreach ($this->absences->during($groups, min(array_column($spans, 0)), max(array_column($spans, 1)), $account) as $entry) {
            $byPerson[$entry->person][] = $entry;
        }
        $collator = new Collator(app()->getLocale());
        $absent = [];
        foreach ($bookings as $booking) {
            [$first, $last] = $spans[$booking->id];
            $found = [];
            foreach (self::assigned($booking, $hidden[$booking->id] ?? false) as $person) {
                foreach ($byPerson[$person] ?? [] as $entry) {
                    if ($entry->first <= $last && $entry->last >= $first) {
                        $found[$person]['id'] = $person;
                        $found[$person]['name'] = $entry->name;
                        $found[$person]['types'][$entry->type] = $entry->type;
                    }
                }
            }
            if ($found !== []) {
                $people = array_values(array_map(static fn (array $person): array => ['id' => $person['id'], 'name' => $person['name'], 'types' => array_values($person['types'])], $found));
                usort($people, static fn (array $a, array $b): int => (int) $collator->compare($a['name'], $b['name']));
                $absent[$booking->id] = $people;
            }
        }

        return $absent;
    }

    /**
     * The absent persons of one booking as one line: "Name (Type, Type), Name (Type)".
     *
     * @param  list<array{id: int, name: string, types: list<string>}>  $people
     */
    public static function written(array $people): string
    {
        return implode(', ', array_map(static fn (array $person): string => $person['name'].' ('.implode(', ', $person['types']).')', $people));
    }

    /** @return list<int> the organizer unless hidden, the contributors, the role holders and the persons responsible for a service */
    private static function assigned(Booking $booking, bool $hidden): array
    {
        return array_values(array_unique([
            ...($booking->organizer === null || $hidden ? [] : [$booking->organizer]),
            ...$booking->contributors,
            ...self::holders($booking->roles),
            ...self::holders($booking->services),
        ]));
    }

    /**
     * @param  list<BookingAssignment>  $assignments
     * @return list<int>
     */
    private static function holders(array $assignments): array
    {
        $persons = [];
        foreach ($assignments as $assignment) {
            if ($assignment->person !== null) {
                $persons[] = $assignment->person;
            }
        }

        return $persons;
    }

    private static function day(DateTimeImmutable $instant, DateTimeZone $zone): string
    {
        return $instant->setTimezone($zone)->format('Y-m-d');
    }
}
