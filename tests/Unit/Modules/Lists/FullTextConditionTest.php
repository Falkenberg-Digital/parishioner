<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Search\SearchWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ConditionText;
use Tests\Support\Requirement;

/** What a full-text query asks of a booking (ADR-0082 item 3). */
#[CoversClass(FullTextCondition::class)]
#[UsesClass(PersonName::class)]
#[UsesClass(BookingCondition::class)]
#[UsesClass(BookingFact::class)]
#[UsesClass(FactTest::class)]
#[UsesClass(RoomSummary::class)]
#[UsesClass(SearchWords::class)]
final class FullTextConditionTest extends TestCase
{
    private const string TEXTS = 'title word_prefix %1$s, short_title word_prefix %1$s, topic word_prefix %1$s, description word_prefix %1$s, internal_remarks word_prefix %1$s';

    private const string PERSONS = 'organizer is %1$s, contributors is %1$s, role_holders is %1$s, service_responsibles is %1$s';

    /**
     * @param  array<int, string>  $rooms  the names by room
     * @param  array<int, array{string, string}>  $people  given and family name by person
     */
    private function condition(array $rooms, array $people): FullTextCondition
    {
        $catalog = self::createStub(ResourceCatalog::class);
        $catalog->method('rooms')->willReturn(array_map(
            static fn (int $id, string $name): RoomSummary => new RoomSummary($id, 1, 1, "R{$id}", $name, 0, 0, null, false, true),
            array_keys($rooms),
            $rooms,
        ));
        $directory = self::createStub(People::class);
        $directory->method('everyone')->willReturn(array_map(static fn (array $name): PersonName => new PersonName($name[0], $name[1]), $people));

        return new FullTextCondition($catalog, $directory);
    }

    #[Requirement('FR-SRC-021')]
    public function test_each_word_begins_a_word_of_one_of_the_texts(): void
    {
        $condition = $this->condition([], [])->condition(['Chor', 'Orgel']);

        self::assertSame('all(any('.sprintf(self::TEXTS, 'Chor').'), any('.sprintf(self::TEXTS, 'Orgel').'))', ConditionText::of($condition));
    }

    #[Requirement('FR-SRC-021')]
    #[Requirement('FR-SRC-025')]
    public function test_a_word_is_also_found_in_the_name_of_a_room_of_the_booking(): void
    {
        $condition = $this->condition([4 => 'Grosser Saal', 5 => 'Kapelle', 9 => 'Saal Nord'], [])->condition(['saal']);

        self::assertSame('all(any('.sprintf(self::TEXTS, 'saal').', rooms is 4|9))', ConditionText::of($condition));
    }

    #[Requirement('FR-SRC-021')]
    #[Requirement('FR-SRC-025')]
    public function test_a_word_is_also_found_in_the_name_of_a_person_assigned_to_the_booking(): void
    {
        $condition = $this->condition([], [21 => ['Anna', 'Keller'], 22 => ['Peter', 'Hauser'], 23 => ['Kelly', 'Meier']])->condition(['kel']);

        self::assertSame('all(any('.sprintf(self::TEXTS, 'kel').', '.sprintf(self::PERSONS, '21|23').'))', ConditionText::of($condition));
    }

    public function test_each_word_names_its_own_rooms_and_persons(): void
    {
        $condition = $this->condition([4 => 'Saal'], [21 => ['Anna', 'Saalfeld']])->condition(['saal', 'anna']);

        self::assertSame(
            'all(any('.sprintf(self::TEXTS, 'saal').', rooms is 4, '.sprintf(self::PERSONS, '21').'), any('.sprintf(self::TEXTS, 'anna').', '.sprintf(self::PERSONS, '21').'))',
            ConditionText::of($condition),
        );
    }

    public function test_without_a_word_no_booking_is_found(): void
    {
        self::assertSame('any()', ConditionText::of($this->condition([4 => 'Saal'], [21 => ['Anna', 'Keller']])->condition([])));
    }
}
