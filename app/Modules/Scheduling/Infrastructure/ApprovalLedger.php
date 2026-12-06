<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\ApprovalCause;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Modules\Scheduling\Domain\ApprovalRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * Writes the approvals of a booking and their append-only history (ADR-0056 items 2, 4 and 5). Called
 * inside the transaction of the save or the decision, with the booking's row locked.
 */
final readonly class ApprovalLedger
{
    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private ResourceCatalog $resources,
    ) {}

    /**
     * Whether each group of a booking with these resources needs approval.
     *
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return array{rooms: bool, equipment: bool}
     */
    public function needed(BookingKind $kind, array $rooms, array $equipment): array
    {
        $blocked = $kind === BookingKind::BlockedPeriod;
        $rooms = array_values(array_filter($this->resources->rooms(), static fn (RoomSummary $room): bool => in_array($room->id, $rooms, true)));
        $equipment = array_values(array_filter($this->resources->equipment(), static fn (EquipmentSummary $piece): bool => in_array($piece->id, $equipment, true)));

        return [
            'rooms' => ApprovalRules::needed($blocked, array_map(static fn (RoomSummary $room): bool => $room->approvalRequired, $rooms)),
            'equipment' => ApprovalRules::needed($blocked, array_map(static fn (EquipmentSummary $piece): bool => $piece->approvalRequired, $equipment)),
        ];
    }

    /**
     * Gives a new booking the state of each group.
     *
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     */
    public function start(int $booking, BookingKind $kind, array $rooms, array $equipment): void
    {
        $needed = $this->needed($kind, $rooms, $equipment);
        $this->db()->table('bookings')->where('id', $booking)->update([
            'room_approval' => ApprovalRules::initial($needed['rooms']),
            'equipment_approval' => ApprovalRules::initial($needed['equipment']),
        ]);
    }

    /**
     * Moves each group of a saved booking to the state the save calls for, and records why.
     *
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @param  list<string>  $changes  the fields the save changed: start, end, rooms, equipment
     */
    public function follow(int $booking, BookingKind $kind, array $rooms, array $equipment, array $changes, int $account): void
    {
        $needed = $this->needed($kind, $rooms, $equipment);
        $current = $this->states($booking);
        foreach (ApprovalGroup::cases() as $group) {
            $touched = ApprovalRules::touched($group->value, $changes);
            $next = ApprovalRules::follow($current[$group->value]->value, $needed[$group->value], $touched !== []);
            if ($next !== null) {
                $cause = ApprovalCause::from($next[1]);
                $this->write($booking, $group, ApprovalState::from($next[0]), $cause, $account, null, $cause === ApprovalCause::Reset ? $touched : []);
            }
        }
    }

    /**
     * The current state of each group.
     *
     * @return array{rooms: ApprovalState, equipment: ApprovalState}
     */
    public function states(int $booking): array
    {
        $row = get_object_vars($this->db()->table('bookings')->where('id', $booking)->first(['room_approval', 'equipment_approval']) ?? (object) []);

        return [
            'rooms' => ApprovalState::tryFrom(is_string($row['room_approval'] ?? null) ? $row['room_approval'] : '') ?? ApprovalState::NotRequired,
            'equipment' => ApprovalState::tryFrom(is_string($row['equipment_approval'] ?? null) ? $row['equipment_approval'] : '') ?? ApprovalState::NotRequired,
        ];
    }

    /**
     * Sets the state of a group, appends it to the history and to the audit trail (FR-BKG-023).
     *
     * @param  list<string>  $changed
     * @return int the entry of the history
     */
    public function write(int $booking, ApprovalGroup $group, ApprovalState $state, ApprovalCause $cause, int $account, ?string $remark, array $changed = []): int
    {
        $column = self::column($group);
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $before = $this->states($booking)[$group->value];
        $this->db()->table('bookings')->where('id', $booking)->update([
            $column => $state->value,
            "{$column}_by" => $account,
            "{$column}_at" => $now,
        ]);
        $entry = $this->db()->table('booking_approvals')->insertGetId([
            'booking_id' => $booking,
            'approval_group' => $group->value,
            'state' => $state->value,
            'remark' => $remark,
            'account_id' => $account,
            'recorded_at' => $now,
            'cause' => $cause->value,
            'changed' => $changed === [] ? null : implode(',', $changed),
        ]);
        $this->audit->record(
            $cause === ApprovalCause::Decision ? 'bookings.approval-decided' : 'bookings.approval-reset',
            'booking',
            $booking,
            [$group->value => $before->value],
            [$group->value => $state->value] + ($changed === [] ? [] : ['changed' => implode(', ', $changed)]),
        );

        return $entry;
    }

    private static function column(ApprovalGroup $group): string
    {
        return $group === ApprovalGroup::Rooms ? 'room_approval' : 'equipment_approval';
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
