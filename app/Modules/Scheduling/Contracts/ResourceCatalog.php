<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The resource catalog of the current tenant (FR-BKG-001 to FR-BKG-010, ADR-0047): buildings, room
 * groups, rooms, equipment and room couplings. Lists come in display order, then by name. Every
 * change is audited; a method that names a record that does not exist throws
 * InvalidArgumentException.
 */
interface ResourceCatalog
{
    /** The longest name of a building, group, room or piece of equipment, and of a site. */
    public const int NAME_LENGTH = 100;

    /** The longest room short code (ADR-0047 item 3). */
    public const int SHORT_CODE_LENGTH = 20;

    /** The longest buffer, in days (ADR-0047 item 4). */
    public const int BUFFER_DAYS = 365;

    /** The longest reason of a coupling (ADR-0047 item 7). */
    public const int REASON_LENGTH = 200;

    /** @return list<BuildingSummary> */
    public function buildings(): array;

    /** @return list<RoomGroupSummary> the standard groups and the one equipment group, which is created when first needed */
    public function groups(): array;

    /** @return list<RoomSummary> */
    public function rooms(): array;

    /** @return list<EquipmentSummary> */
    public function equipment(): array;

    /** @return list<CouplingSummary> by blocking room, then blocked room */
    public function couplings(): array;

    public function addBuilding(BuildingDetails $details): int|ResourceProblem;

    /** Changes name, site and colour; the parish of a building never changes. */
    public function changeBuilding(int $building, string $name, string $site, ?string $colour): ?ResourceProblem;

    public function addGroup(string $name): int|ResourceProblem;

    public function renameGroup(int $group, string $name): ?ResourceProblem;

    public function addRoom(RoomDetails $details): int|ResourceProblem;

    public function changeRoom(int $room, RoomDetails $details): ?ResourceProblem;

    public function addEquipment(EquipmentDetails $details): int|ResourceProblem;

    public function changeEquipment(int $equipment, EquipmentDetails $details): ?ResourceProblem;

    /** Deactivates or reactivates a building, group, room or piece of equipment (ADR-0047 item 9). */
    public function setActive(ResourceKind $kind, int $id, bool $active): ?ResourceProblem;

    /** Moves an entry one place earlier (-1) or later (1) in the order of its kind. */
    public function move(ResourceKind $kind, int $id, int $step): void;

    public function couple(int $blockingRoom, int $blockedRoom, ?string $reason): int|ResourceProblem;

    public function changeCoupling(int $coupling, ?string $reason): ?ResourceProblem;

    public function uncouple(int $coupling): void;
}
