<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Modules\Scheduling\Infrastructure\SlotTable;
use Eris\Generators;
use Eris\TestTrait;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The no-overlap property of the guard (ADR-0054, plan P2 step 4): after any sequence of saves,
 * cancellations, moves and deletions, no two bookings that hold their resources overlap on one room
 * or piece of equipment or on two coupled rooms, and the slots are exactly those the bookings hold.
 */
#[CoversClass(SlotTable::class)]
#[CoversClass(BookingTable::class)]
final class NoOverlapPropertyTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;
    use TestTrait;

    /** @var list<int> */
    private array $rooms;

    private int $beamer;

    private int $martin;

    private int $anna;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        foreach (['STM-SAAL', 'STM-FOY', 'STM-KAP'] as $code) {
            $room = $catalog->addRoom(new RoomDetails($building, $group, $code, $code));
            self::assertIsInt($room);
            $this->rooms[] = $room;
        }
        self::assertIsInt($catalog->couple($this->rooms[0], $this->rooms[1], null));
        self::assertIsInt($catalog->couple($this->rooms[2], $this->rooms[1], null));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($beamer);
        $this->beamer = $beamer;
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::MaintainResources)]);
    }

    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-008')]
    #[Requirement('FR-BKG-038')]
    public function test_no_two_holding_bookings_ever_overlap_on_a_resource(): void
    {
        $operation = Generators::tuple(
            Generators::choose(0, 3),
            Generators::choose(0, 5),
            Generators::choose(0, 4),
            Generators::choose(1, 4),
            Generators::choose(1, 7),
            Generators::bool(),
            Generators::choose(0, 9),
        );
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::vector(8, $operation))
            // Shrinking replays the sequence against the database many times over; the operations are in the message instead.
            ->disableShrinking()
            ->then(function (array $operations): void {
                foreach (['booking_slots', 'booking_parishes', 'booking_rooms', 'booking_equipment', 'bookings'] as $table) {
                    DB::table($table)->delete();
                }
                $bookings = $this->app->make(Bookings::class);
                $ids = [];
                foreach ($operations as [$action, $kind, $hour, $hours, $rooms, $equipment, $target]) {
                    $draft = $this->draft($kind, $hour, $hours, $rooms, $equipment);
                    $id = $ids === [] ? null : $ids[$target % count($ids)];
                    if ($action === 0 || $id === null) {
                        $created = $bookings->create($draft, $this->account);
                        if ($created instanceof BookingProblems && $created->warnings !== []) {
                            $created = $bookings->create(self::confirming($draft, $created), $this->account);
                        }
                        if (is_int($created)) {
                            $ids[] = $created;
                        }
                    } elseif ($action === 3) {
                        $bookings->delete($id, $this->account);
                        $ids = array_values(array_diff($ids, [$id]));
                    } elseif ($bookings->find($id)?->kind === $draft->kind) {
                        $problems = $bookings->update($id, $draft, $this->account);
                        if ($problems !== null && $problems->warnings !== []) {
                            $bookings->update($id, self::confirming($draft, $problems), $this->account);
                        }
                    }
                }
                $this->assertNoOverlap($bookings->all(), (string) json_encode($operations));
            });
    }

    private static function confirming(BookingDraft $draft, BookingProblems $problems): BookingDraft
    {
        return new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn (Obstacle $warning): string => $warning->key(), $problems->warnings)]);
    }

    private function draft(int $kind, int $hour, int $hours, int $rooms, bool $equipment): BookingDraft
    {
        $start = sprintf('2026-12-20 %02d:00', 8 + $hour);
        $end = sprintf('2026-12-20 %02d:00', 8 + $hour + $hours);
        $chosen = array_values(array_filter($this->rooms, static fn (int $room, int $index): bool => ($rooms & (1 << $index)) !== 0, ARRAY_FILTER_USE_BOTH));
        $named = ['rooms' => $chosen, 'equipment' => $equipment ? [$this->beamer] : []];

        $fields = match ($kind) {
            0, 1, 2 => ['kind' => BookingKind::Event, 'title' => 'Anlass', 'status' => [EventStatus::Confirmed, EventStatus::Planned, EventStatus::Cancelled][$kind], 'organizer' => $this->anna, 'parishes' => [$this->martin]],
            3, 4 => ['kind' => BookingKind::Rental, 'title' => 'Vermietung', 'rentalStatus' => $this->catalogId($kind === 3 ? RentalStatus::Requested : RentalStatus::Confirmed), 'externalPartyName' => 'Familie Huber', 'parishes' => [$this->martin]],
            default => ['kind' => BookingKind::BlockedPeriod, 'title' => 'Sperre', 'blockReason' => $this->catalogId(BlockReason::Repair)],
        };

        return new BookingDraft(...[...$fields, 'start' => $start, 'end' => $end, ...$named]);
    }

    /** @param list<Booking> $all */
    private function assertNoOverlap(array $all, string $operations): void
    {
        $holding = array_values(array_filter($all, static fn (Booking $booking): bool => BookingRules::occupies($booking->kind->value, $booking->status?->value) && $booking->rooms !== [] || BookingRules::occupies($booking->kind->value, $booking->status?->value) && $booking->equipment !== []));
        $coupled = static fn (int $a, int $b): bool => $a === $b || in_array([$a, $b], [[0, 1], [1, 0], [2, 1], [1, 2]], true);
        $index = array_flip($this->rooms);
        foreach ($holding as $i => $one) {
            foreach (array_slice($holding, $i + 1) as $other) {
                if ($one->startsAt >= $other->endsAt || $other->startsAt >= $one->endsAt) {
                    continue;
                }
                self::assertSame([], array_intersect($one->equipment, $other->equipment), "Equipment is held twice after {$operations}.");
                foreach ($one->rooms as $room) {
                    foreach ($other->rooms as $otherRoom) {
                        self::assertFalse($coupled($index[$room], $index[$otherRoom]), "Bookings {$one->id} and {$other->id} overlap on rooms {$room} and {$otherRoom} after {$operations}.");
                    }
                }
            }
        }
        $expected = [];
        foreach ($holding as $booking) {
            foreach ([['room', $booking->rooms], ['equipment', $booking->equipment]] as [$kind, $ids]) {
                foreach ($ids as $id) {
                    $expected[] = "{$kind} {$id} {$booking->id} ".$booking->startsAt->format('Y-m-d H:i:s');
                }
            }
        }
        $stored = DB::table('booking_slots')->get()->map(static fn (object $row): string => "{$row->resource_kind} {$row->resource_id} {$row->booking_id} {$row->starts_at}")->all();
        sort($expected);
        sort($stored);
        self::assertSame($expected, $stored, "The slots are exactly those the bookings hold after {$operations}.");
    }
}
