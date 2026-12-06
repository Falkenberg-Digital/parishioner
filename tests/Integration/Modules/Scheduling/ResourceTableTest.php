<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\BuildingSummary;
use App\Modules\Scheduling\Contracts\CouplingSummary;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\ResourceProblem;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\RoomGroupKind;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Modules\Scheduling\Domain\ResourceRules;
use App\Modules\Scheduling\Infrastructure\DisplayOrder;
use App\Modules\Scheduling\Infrastructure\ResourceTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The resource catalog of a tenant (FR-BKG-001 to FR-BKG-010, ADR-0047). */
#[CoversClass(ResourceTable::class)]
#[CoversClass(BuildingDetails::class)]
#[CoversClass(BuildingSummary::class)]
#[CoversClass(CouplingSummary::class)]
#[CoversClass(EquipmentDetails::class)]
#[CoversClass(EquipmentSummary::class)]
#[CoversClass(RoomDetails::class)]
#[CoversClass(RoomGroupSummary::class)]
#[CoversClass(RoomSummary::class)]
#[UsesClass(ResourceRules::class)]
#[UsesClass(DisplayOrder::class)]
final class ResourceTableTest extends TestCase
{
    use TenantDatabases;

    private ResourceCatalog $catalog;

    private int $martin;

    private int $baden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = $this->app->make(ResourceCatalog::class);
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $this->martin = $martin;
        $this->baden = $baden;
    }

    private function building(string $name = 'Pfarreizentrum', ?int $parish = null): int
    {
        $id = $this->catalog->addBuilding(new BuildingDetails($parish ?? $this->martin, $name, 'Kirchplatz 1'));
        self::assertIsInt($id);

        return $id;
    }

    private function group(string $name = 'Zentrum'): int
    {
        $id = $this->catalog->addGroup($name);
        self::assertIsInt($id);

        return $id;
    }

    private function room(string $code, ?int $building = null, ?int $group = null): int
    {
        $id = $this->catalog->addRoom(new RoomDetails($building ?? $this->building(), $group ?? $this->group(), $code, 'Saal '.$code));
        self::assertIsInt($id);

        return $id;
    }

    private function equipmentGroup(): int
    {
        foreach ($this->catalog->groups() as $group) {
            if ($group->kind === RoomGroupKind::Equipment) {
                return $group->id;
            }
        }
        self::fail('No equipment group.');
    }

    /** @return list<array{string, string|int|null, mixed, mixed}> the records of the catalog, oldest first */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'resources.'));

        return array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records));
    }

    #[Requirement('FR-BKG-001')]
    #[Requirement('FR-BKG-002')]
    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-ADM-010')]
    #[Requirement('FR-ADM-011')]
    public function test_a_room_is_in_a_building_of_a_parish_and_carries_its_code(): void
    {
        $building = $this->catalog->addBuilding(new BuildingDetails($this->martin, ' Pfarreizentrum ', 'Kirchplatz 1', '#36C'));
        $group = $this->group();
        self::assertIsInt($building);
        $room = $this->catalog->addRoom(new RoomDetails($building, $group, 'stm-saal', 'Grosser Saal', 1, 2, null, true));
        self::assertIsInt($room);

        self::assertEquals([new BuildingSummary($building, $this->martin, 'Pfarreizentrum', 'Kirchplatz 1', '#3366cc', true)], $this->catalog->buildings());
        self::assertEquals([new RoomSummary($room, $building, $group, 'STM-SAAL', 'Grosser Saal', 1, 2, null, true, true)], $this->catalog->rooms());
    }

    #[Requirement('FR-BKG-001')]
    #[Requirement('FR-ADM-010')]
    public function test_a_building_needs_an_active_parish_and_valid_values(): void
    {
        $parishes = $this->app->make(Parishes::class);
        $parishes->setActive($this->baden, false);

        self::assertSame(ResourceProblem::UnknownParish, $this->catalog->addBuilding(new BuildingDetails(999, 'Haus', 'Ort')));
        self::assertSame(ResourceProblem::InactiveParish, $this->catalog->addBuilding(new BuildingDetails($this->baden, 'Haus', 'Ort')));
        self::assertSame(ResourceProblem::InvalidName, $this->catalog->addBuilding(new BuildingDetails($this->martin, ' ', 'Ort')));
        self::assertSame(ResourceProblem::InvalidSite, $this->catalog->addBuilding(new BuildingDetails($this->martin, 'Haus', '')));
        self::assertSame(ResourceProblem::InvalidColour, $this->catalog->addBuilding(new BuildingDetails($this->martin, 'Haus', 'Ort', 'blue')));
        self::assertSame([], $this->catalog->buildings());

        $building = $this->building();
        self::assertSame(ResourceProblem::InvalidSite, $this->catalog->changeBuilding($building, 'Haus', ' ', null));
        self::assertNull($this->catalog->changeBuilding($building, 'Kirchgemeindehaus', 'Kirchplatz 2', '#000000'));
        self::assertEquals([new BuildingSummary($building, $this->martin, 'Kirchgemeindehaus', 'Kirchplatz 2', '#000000', true)], $this->catalog->buildings());
    }

    #[Requirement('FR-BKG-002')]
    #[Requirement('FR-ADM-011')]
    public function test_room_codes_are_unique_and_carry_the_parish_prefix(): void
    {
        $building = $this->building();
        $group = $this->group();
        $saal = $this->room('STM-SAAL', $building, $group);
        $other = $this->room('STM-RAUM', $building, $group);

        self::assertSame(ResourceProblem::ShortCodeTaken, $this->catalog->addRoom(new RoomDetails($building, $group, 'stm-saal', 'Doppelt')));
        self::assertSame(ResourceProblem::InvalidShortCode, $this->catalog->addRoom(new RoomDetails($building, $group, 'BAD-SAAL', 'Falsch')));
        self::assertSame(ResourceProblem::ShortCodeTaken, $this->catalog->changeRoom($other, new RoomDetails($building, $group, 'STM-SAAL', 'Raum')));
        // A room keeps its own code when it is changed, and may take a new one.
        self::assertNull($this->catalog->changeRoom($saal, new RoomDetails($building, $group, 'STM-SAAL', 'Grosser Saal')));
        self::assertNull($this->catalog->changeRoom($saal, new RoomDetails($building, $group, 'STM-GS', 'Grosser Saal')));
        self::assertSame(['STM-GS', 'STM-RAUM'], array_map(static fn (RoomSummary $room): string => $room->shortCode, $this->catalog->rooms()));
    }

    #[Requirement('FR-BKG-003')]
    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-ADM-010')]
    #[Requirement('FR-ADM-011')]
    #[Requirement('FR-ADM-012')]
    public function test_a_room_needs_an_active_building_and_standard_group_and_valid_values(): void
    {
        $building = $this->building();
        $group = $this->group();
        $closed = $this->building('Altbau');
        $this->catalog->setActive(ResourceKind::Building, $closed, false);
        $old = $this->group('Alt');
        $this->catalog->setActive(ResourceKind::Group, $old, false);

        $refused = [
            'name' => [new RoomDetails($building, $group, 'STM-A', ''), ResourceProblem::InvalidName],
            'no building' => [new RoomDetails(999, $group, 'STM-A', 'A'), ResourceProblem::UnknownBuilding],
            'deactivated building' => [new RoomDetails($closed, $group, 'STM-A', 'A'), ResourceProblem::UnknownBuilding],
            'no group' => [new RoomDetails($building, 999, 'STM-A', 'A'), ResourceProblem::UnknownGroup],
            'deactivated group' => [new RoomDetails($building, $old, 'STM-A', 'A'), ResourceProblem::UnknownGroup],
            'equipment group' => [new RoomDetails($building, $this->equipmentGroup(), 'STM-A', 'A'), ResourceProblem::UnknownGroup],
            'buffer before' => [new RoomDetails($building, $group, 'STM-A', 'A', -1), ResourceProblem::InvalidBuffer],
            'buffer after' => [new RoomDetails($building, $group, 'STM-A', 'A', 0, 366), ResourceProblem::InvalidBuffer],
            'colour' => [new RoomDetails($building, $group, 'STM-A', 'A', 0, 0, '#12'), ResourceProblem::InvalidColour],
        ];
        foreach ($refused as $case => [$details, $problem]) {
            self::assertSame($problem, $this->catalog->addRoom($details), $case);
        }
        self::assertSame([], $this->catalog->rooms());
        $room = $this->catalog->addRoom(new RoomDetails($building, $group, 'STM-A', 'A', 0, 365));
        self::assertIsInt($room);
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-ADM-010')]
    #[Requirement('FR-ADM-012')]
    public function test_a_room_keeps_a_deactivated_building_or_group_and_moves_only_within_its_parish(): void
    {
        $building = $this->building();
        $group = $this->group();
        $room = $this->room('STM-SAAL', $building, $group);
        $this->catalog->setActive(ResourceKind::Building, $building, false);
        $this->catalog->setActive(ResourceKind::Group, $group, false);

        self::assertNull($this->catalog->changeRoom($room, new RoomDetails($building, $group, 'STM-SAAL', 'Saal neu')));
        $baden = $this->building('Baden', $this->baden);
        self::assertSame(ResourceProblem::OtherParish, $this->catalog->changeRoom($room, new RoomDetails($baden, $group, 'STM-SAAL', 'Saal')));
        $neighbour = $this->building('Neubau');
        $newGroup = $this->group('Neu');
        self::assertNull($this->catalog->changeRoom($room, new RoomDetails($neighbour, $newGroup, 'STM-SAAL', 'Saal')));
        self::assertSame(ResourceProblem::UnknownBuilding, $this->catalog->changeRoom($room, new RoomDetails($building, $newGroup, 'STM-SAAL', 'Saal')));
        self::assertSame(ResourceProblem::UnknownGroup, $this->catalog->changeRoom($room, new RoomDetails($neighbour, $group, 'STM-SAAL', 'Saal')));
        self::assertSame($neighbour, $this->catalog->rooms()[0]->buildingId);
    }

    #[Requirement('FR-BKG-003')]
    public function test_every_tenant_holds_one_equipment_group_that_stays(): void
    {
        $group = $this->equipmentGroup();
        $this->catalog->addEquipment(new EquipmentDetails('Beamer'));
        $standard = $this->group();

        self::assertEquals([new RoomGroupSummary($group, null, RoomGroupKind::Equipment, true), new RoomGroupSummary($standard, 'Zentrum', RoomGroupKind::Standard, true)], $this->catalog->groups());
        self::assertSame(1, DB::connection()->table('room_groups')->where('kind', 'equipment')->count());
        self::assertSame(ResourceProblem::EquipmentGroupFixed, $this->catalog->renameGroup($group, 'Geräte'));
        self::assertSame(ResourceProblem::EquipmentGroupFixed, $this->catalog->setActive(ResourceKind::Group, $group, false));
        self::assertSame(ResourceProblem::InvalidName, $this->catalog->addGroup(''));
        self::assertSame(ResourceProblem::InvalidName, $this->catalog->renameGroup($standard, ''));
        self::assertNull($this->catalog->renameGroup($standard, 'Kirchenzentrum'));
        $this->catalog->move(ResourceKind::Group, $standard, -1);
        self::assertSame([$standard, $group], array_map(static fn (RoomGroupSummary $summary): int => $summary->id, $this->catalog->groups()));
    }

    #[Requirement('FR-BKG-004')]
    #[Requirement('FR-ADM-013')]
    public function test_equipment_is_free_standing_or_attached_to_an_active_room(): void
    {
        $room = $this->room('STM-SAAL');
        $beamer = $this->catalog->addEquipment(new EquipmentDetails('Beamer', $room, '#ff0000', true));
        $organ = $this->catalog->addEquipment(new EquipmentDetails('Orgel'));
        self::assertIsInt($beamer);
        self::assertIsInt($organ);

        self::assertSame(ResourceProblem::UnknownRoom, $this->catalog->addEquipment(new EquipmentDetails('Flügel', 999)));
        self::assertSame(ResourceProblem::InvalidName, $this->catalog->addEquipment(new EquipmentDetails(' ')));
        self::assertSame(ResourceProblem::InvalidColour, $this->catalog->addEquipment(new EquipmentDetails('Flügel', null, 'x')));
        $this->catalog->setActive(ResourceKind::Room, $room, false);
        self::assertSame(ResourceProblem::UnknownRoom, $this->catalog->changeEquipment($organ, new EquipmentDetails('Orgel', $room)));
        // An attachment to a room that was deactivated since stays.
        self::assertNull($this->catalog->changeEquipment($beamer, new EquipmentDetails('Beamer HD', $room, null, false)));
        self::assertNull($this->catalog->changeEquipment($organ, new EquipmentDetails('Orgel', null)));
        self::assertEquals([
            new EquipmentSummary($beamer, $room, 'Beamer HD', null, false, true),
            new EquipmentSummary($organ, null, 'Orgel', null, false, true),
        ], $this->catalog->equipment());
    }

    #[Requirement('FR-BKG-007')]
    #[Requirement('FR-BKG-009')]
    #[Requirement('FR-ADM-014')]
    public function test_a_coupling_is_a_directed_rule_between_two_active_rooms(): void
    {
        $building = $this->building();
        $group = $this->group();
        $hall = $this->room('STM-SAAL', $building, $group);
        $foyer = $this->room('STM-FOYER', $building, $group);
        $closed = $this->room('STM-ALT', $building, $group);
        $this->catalog->setActive(ResourceKind::Room, $closed, false);

        $coupling = $this->catalog->couple($hall, $foyer, ' Gemeinsamer  Eingang ');
        self::assertIsInt($coupling);
        $back = $this->catalog->couple($foyer, $hall, null);
        self::assertIsInt($back);
        self::assertSame(ResourceProblem::CouplingExists, $this->catalog->couple($hall, $foyer, null));
        self::assertSame(ResourceProblem::SameRoom, $this->catalog->couple($hall, $hall, null));
        self::assertSame(ResourceProblem::UnknownRoom, $this->catalog->couple($hall, $closed, null));
        self::assertSame(ResourceProblem::UnknownRoom, $this->catalog->couple(999, $hall, null));
        self::assertSame(ResourceProblem::InvalidReason, $this->catalog->couple($hall, $foyer, str_repeat('x', 201)));
        self::assertSame(ResourceProblem::InvalidReason, $this->catalog->changeCoupling($coupling, str_repeat('x', 201)));

        self::assertNull($this->catalog->changeCoupling($coupling, 'Akustik'));
        self::assertEquals([new CouplingSummary($coupling, $hall, $foyer, 'Akustik'), new CouplingSummary($back, $foyer, $hall, null)], $this->catalog->couplings());
        $this->catalog->uncouple($back);
        self::assertEquals([new CouplingSummary($coupling, $hall, $foyer, 'Akustik')], $this->catalog->couplings());
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-BKG-009')]
    public function test_every_change_is_audited_and_an_unchanged_value_is_not(): void
    {
        $building = $this->building();
        $this->catalog->changeBuilding($building, 'Pfarreizentrum', 'Kirchplatz 1', null);
        $this->catalog->changeBuilding($building, 'Zentrum', 'Kirchplatz 1', null);
        $this->catalog->setActive(ResourceKind::Building, $building, false);
        $this->catalog->setActive(ResourceKind::Building, $building, false);
        $this->catalog->setActive(ResourceKind::Building, $building, true);
        $second = $this->building('Neubau');
        $this->catalog->move(ResourceKind::Building, $second, -1);
        $this->catalog->move(ResourceKind::Building, $second, -1);
        $group = $this->group();
        $room = $this->room('STM-SAAL', $second, $group);
        $other = $this->room('STM-FOYER', $second, $group);
        $this->catalog->changeRoom($room, new RoomDetails($second, $group, 'STM-SAAL', 'Saal STM-SAAL', 0, 0, null, true));
        $coupling = $this->catalog->couple($room, $other, 'Eingang');
        self::assertIsInt($coupling);
        $this->catalog->changeCoupling($coupling, 'Eingang');
        $this->catalog->changeCoupling($coupling, null);
        $this->catalog->uncouple($coupling);

        self::assertSame([
            ['resources.building-added', (string) $building, null, ['parish_id' => $this->martin, 'name' => 'Pfarreizentrum', 'site' => 'Kirchplatz 1', 'colour' => null]],
            ['resources.building-changed', (string) $building, ['name' => 'Pfarreizentrum'], ['name' => 'Zentrum']],
            ['resources.building-deactivated', (string) $building, null, null],
            ['resources.building-reactivated', (string) $building, null, null],
            ['resources.building-added', (string) $second, null, ['parish_id' => $this->martin, 'name' => 'Neubau', 'site' => 'Kirchplatz 1', 'colour' => null]],
            ['resources.building-moved', (string) $second, ['position' => 2], ['position' => 1]],
            ['resources.group-added', (string) $group, null, ['kind' => 'standard', 'name' => 'Zentrum']],
            ['resources.room-added', (string) $room, null, ['building_id' => $second, 'room_group_id' => $group, 'short_code' => 'STM-SAAL', 'name' => 'Saal STM-SAAL', 'buffer_days_before' => 0, 'buffer_days_after' => 0, 'colour' => null, 'approval_required' => false]],
            ['resources.room-added', (string) $other, null, ['building_id' => $second, 'room_group_id' => $group, 'short_code' => 'STM-FOYER', 'name' => 'Saal STM-FOYER', 'buffer_days_before' => 0, 'buffer_days_after' => 0, 'colour' => null, 'approval_required' => false]],
            ['resources.room-changed', (string) $room, ['approval_required' => false], ['approval_required' => true]],
            ['resources.coupling-added', (string) $coupling, null, ['blocking_room' => $room, 'blocked_room' => $other, 'reason' => 'Eingang']],
            ['resources.coupling-changed', (string) $coupling, ['reason' => 'Eingang'], ['reason' => null]],
            ['resources.coupling-removed', (string) $coupling, ['blocking_room' => $room, 'blocked_room' => $other, 'reason' => null], null],
        ], $this->audited());
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-ADM-012')]
    public function test_entries_are_reordered_one_place_at_a_time(): void
    {
        $first = $this->catalog->addEquipment(new EquipmentDetails('Beamer'));
        $second = $this->catalog->addEquipment(new EquipmentDetails('Anlage'));
        self::assertIsInt($first);
        self::assertIsInt($second);
        $names = fn (): array => array_map(static fn (EquipmentSummary $piece): string => $piece->name, $this->catalog->equipment());

        self::assertSame(['Beamer', 'Anlage'], $names());
        $this->catalog->move(ResourceKind::Equipment, $first, -1);
        $this->catalog->move(ResourceKind::Equipment, $second, 1);
        self::assertSame(['Beamer', 'Anlage'], $names());
        $this->catalog->move(ResourceKind::Equipment, $first, 1);
        self::assertSame(['Anlage', 'Beamer'], $names());

        $this->expectException(InvalidArgumentException::class);
        $this->catalog->move(ResourceKind::Equipment, $first, 2);
    }

    /** @return iterable<string, array{callable(ResourceCatalog): mixed}> */
    public static function missing(): iterable
    {
        yield 'change a building' => [static fn (ResourceCatalog $catalog): mixed => $catalog->changeBuilding(999, 'A', 'B', null)];
        yield 'rename a group' => [static fn (ResourceCatalog $catalog): mixed => $catalog->renameGroup(999, 'A')];
        yield 'change a room' => [static fn (ResourceCatalog $catalog): mixed => $catalog->changeRoom(999, new RoomDetails(1, 1, 'A', 'A'))];
        yield 'change equipment' => [static fn (ResourceCatalog $catalog): mixed => $catalog->changeEquipment(999, new EquipmentDetails('A'))];
        yield 'deactivate' => [static fn (ResourceCatalog $catalog): mixed => $catalog->setActive(ResourceKind::Room, 999, false)];
        yield 'move' => [static fn (ResourceCatalog $catalog): mixed => $catalog->move(ResourceKind::Building, 999, 1)];
        yield 'change a coupling' => [static fn (ResourceCatalog $catalog): mixed => $catalog->changeCoupling(999, null)];
        yield 'remove a coupling' => [static fn (ResourceCatalog $catalog): mixed => $catalog->uncouple(999)];
    }

    /** @param callable(ResourceCatalog): mixed $change */
    #[DataProvider('missing')]
    #[Requirement('FR-BKG-006')]
    public function test_a_change_of_a_record_that_does_not_exist_is_refused(callable $change): void
    {
        $this->expectException(InvalidArgumentException::class);
        $change($this->catalog);
    }

    #[Requirement('FR-BKG-006')]
    public function test_the_catalog_is_the_tenants_own(): void
    {
        $this->room('STM-SAAL');

        self::assertSame([], $this->asTenantB(fn (): array => $this->catalog->rooms()));
        self::assertSame([], $this->asTenantB(fn (): array => $this->catalog->buildings()));
    }
}
