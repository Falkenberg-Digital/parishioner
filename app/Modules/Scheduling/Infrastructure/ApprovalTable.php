<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Scheduling\Contracts\ApprovalCause;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalProblem;
use App\Modules\Scheduling\Contracts\ApprovalQueueEntry;
use App\Modules\Scheduling\Contracts\ApprovalRecord;
use App\Modules\Scheduling\Contracts\ApprovalRefusal;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Domain\ApprovalRules;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\ChangeRules;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The approvals of the current tenant (ADR-0056): decisions refused on a hard conflict and recorded
 * with the soft conflicts and tight turnarounds of the group, the history of a booking, and the queue
 * of an approver.
 */
final readonly class ApprovalTable implements Approvals
{
    public function __construct(
        private DatabaseManager $databases,
        private Bookings $bookings,
        private Availability $availability,
        private Permissions $permissions,
        private ResourceCatalog $resources,
        private ApprovalLedger $ledger,
        private ChangeEvents $events,
        private ConflictTrace $trace,
    ) {}

    public function decide(int $booking, ApprovalGroup $group, bool $approve, ?string $remark, int $account): ?ApprovalRefusal
    {
        return $this->db()->transaction(function () use ($booking, $group, $approve, $remark, $account): ?ApprovalRefusal {
            // The booking's row is locked first, so that a save cannot move it between the check and the decision.
            $this->db()->table('bookings')->where('id', $booking)->lockForUpdate()->first(['id']);
            $record = $this->bookings->find($booking) ?? throw new InvalidArgumentException("No booking {$booking}.");
            $text = BookingRules::text($remark ?? '', self::REMARK_LENGTH);
            $problem = match (true) {
                $record->deletedAt !== null => ApprovalProblem::Deleted,
                self::state($record, $group) === ApprovalState::NotRequired => ApprovalProblem::NotRequired,
                ! $this->mayDecide($record, $group, $account) => ApprovalProblem::NotPermitted,
                $text === false => ApprovalProblem::RemarkTooLong,
                default => null,
            };
            if ($problem !== null) {
                return new ApprovalRefusal($problem);
            }
            $obstacles = $this->obstacles($record, $group);
            $conflicts = self::hard($obstacles);
            if ($approve && $conflicts !== []) {
                return new ApprovalRefusal(ApprovalProblem::Conflict, $conflicts);
            }
            $types = array_map(static fn (Obstacle $obstacle): ObstacleType => $obstacle->type, $obstacles);
            $state = ApprovalRules::decided($approve, in_array(ObstacleType::Soft, $types, true), in_array(ObstacleType::Tight, $types, true));
            $entry = $this->ledger->write($record->id, $group, ApprovalState::from($state), ApprovalCause::Decision, $account, $text);
            if ($approve) {
                // A granted approval refers to the conflicts that were resolved before it (FR-BKG-035 criterion 3).
                $this->trace->refer($entry, $record->id, $group->kind());
            }
            $this->events->record($record->id, BookingChangeKind::Approval, ChangeRules::approvals([$group->value => self::state($record, $group)->value], [$group->value => $state]), $account);

            return null;
        });
    }

    public function mayDecide(Booking $booking, ApprovalGroup $group, int $account): bool
    {
        if ($booking->deletedAt !== null || self::state($booking, $group) === ApprovalState::NotRequired) {
            return false;
        }
        if ($group === ApprovalGroup::Equipment) {
            return $this->permissions->allows($account, Permission::ApproveEquipment);
        }
        $parishes = [];
        foreach ($this->resources->buildings() as $building) {
            $parishes[$building->id] = $building->parishId;
        }
        foreach ($this->resources->rooms() as $room) {
            if ($room->approvalRequired && in_array($room->id, $booking->rooms, true)
                && ! $this->permissions->allows($account, Permission::ApproveRooms, $parishes[$room->buildingId] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function history(int $booking): array
    {
        $rows = $this->db()->table('booking_approvals')->where('booking_id', $booking)->orderBy('id')->get()->all();
        $referred = $this->trace->referred($booking);

        return array_values(array_map(static function (object $row) use ($referred): ApprovalRecord {
            $fields = get_object_vars($row);
            $changed = is_string($fields['changed'] ?? null) ? explode(',', $fields['changed']) : [];
            $at = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', is_string($fields['recorded_at'] ?? null) ? $fields['recorded_at'] : '', new DateTimeZone('UTC'));

            return new ApprovalRecord(
                ApprovalGroup::from(self::text($fields['approval_group'] ?? null)),
                ApprovalState::from(self::text($fields['state'] ?? null)),
                ApprovalCause::from(self::text($fields['cause'] ?? null)),
                is_numeric($fields['account_id'] ?? null) ? (int) $fields['account_id'] : null,
                $at === false ? throw new InvalidArgumentException('A stored time is not readable.') : $at,
                is_string($fields['remark'] ?? null) ? $fields['remark'] : null,
                $changed,
                $referred[is_numeric($fields['id'] ?? null) ? (int) $fields['id'] : 0] ?? [],
            );
        }, $rows));
    }

    public function queue(int $account): array
    {
        $entries = [];
        foreach ($this->bookings->all() as $booking) {
            $groups = array_values(array_filter(
                ApprovalGroup::cases(),
                fn (ApprovalGroup $group): bool => self::state($booking, $group) === ApprovalState::NotApproved && $this->mayDecide($booking, $group, $account),
            ));
            if ($groups !== []) {
                $conflicts = array_merge(...array_map(fn (ApprovalGroup $group): array => self::hard($this->obstacles($booking, $group)), $groups));
                $entries[] = new ApprovalQueueEntry($booking, $groups, $conflicts);
            }
        }

        return $entries;
    }

    public function mayApprove(int $account): bool
    {
        $held = $this->permissions->held($account);

        return in_array(Permission::ApproveRooms, $held, true) || in_array(Permission::ApproveEquipment, $held, true);
    }

    /** @return list<Obstacle> the obstacles of the booking on the resources of the group */
    private function obstacles(Booking $booking, ApprovalGroup $group): array
    {
        return array_values(array_filter($this->availability->of($booking), static fn (Obstacle $obstacle): bool => $obstacle->kind === $group->kind()));
    }

    /**
     * @param  list<Obstacle>  $obstacles
     * @return list<HardConflict>
     */
    private static function hard(array $obstacles): array
    {
        return array_values(array_map(
            static fn (Obstacle $obstacle): HardConflict => new HardConflict($obstacle->kind, $obstacle->resource, $obstacle->booking, $obstacle->coupling),
            array_filter($obstacles, static fn (Obstacle $obstacle): bool => ! $obstacle->type->isWarning()),
        ));
    }

    private static function state(Booking $booking, ApprovalGroup $group): ApprovalState
    {
        return $group === ApprovalGroup::Rooms ? $booking->roomApproval : $booking->equipmentApproval;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
