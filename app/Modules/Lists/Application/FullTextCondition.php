<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\FullText;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Search\SearchWords;

/**
 * The full-text condition (ADR-0082 item 3). The texts of a booking are tested in the database;
 * rooms and persons are catalogues read whole, so their names are matched here, by the same rule,
 * and handed to the database as identifiers.
 */
final readonly class FullTextCondition implements FullText
{
    /** The stored text attributes a full-text query covers. */
    public const array TEXTS = [BookingFact::Title, BookingFact::ShortTitle, BookingFact::Topic, BookingFact::Description, BookingFact::InternalRemarks];

    /** Where a booking names the persons assigned to it. */
    public const array PERSONS = [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles];

    public function __construct(private ResourceCatalog $resources, private People $people) {}

    public function condition(array $words): BookingCondition
    {
        if ($words === []) {
            return BookingCondition::any();
        }
        $rooms = $this->resources->rooms();
        $people = $this->people->everyone();

        return BookingCondition::all(...array_map(static fn (string $word): BookingCondition => self::word($word, $rooms, $people), $words));
    }

    /**
     * @param  list<RoomSummary>  $rooms
     * @param  array<int, PersonName>  $people
     */
    private static function word(string $word, array $rooms, array $people): BookingCondition
    {
        $parts = array_map(static fn (BookingFact $fact): BookingCondition => BookingCondition::test($fact, FactTest::WordPrefix, [$word]), self::TEXTS);
        $named = [];
        foreach ($rooms as $room) {
            if (SearchWords::found([$word], [$room->name])) {
                $named[] = $room->id;
            }
        }
        if ($named !== []) {
            $parts[] = BookingCondition::test(BookingFact::Rooms, FactTest::Is, $named);
        }
        $persons = [];
        foreach ($people as $id => $name) {
            if (SearchWords::found([$word], [$name->given, $name->family])) {
                $persons[] = $id;
            }
        }
        if ($persons !== []) {
            foreach (self::PERSONS as $fact) {
                $parts[] = BookingCondition::test($fact, FactTest::Is, $persons);
            }
        }

        return BookingCondition::any(...$parts);
    }
}
