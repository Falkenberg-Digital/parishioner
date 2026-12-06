<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalCause;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalProblem;
use App\Modules\Scheduling\Contracts\ApprovalQueueEntry;
use App\Modules\Scheduling\Contracts\ApprovalRecord;
use App\Modules\Scheduling\Contracts\ApprovalRefusal;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\ApprovalRules;
use App\Modules\Scheduling\Infrastructure\ApprovalLedger;
use App\Modules\Scheduling\Infrastructure\ApprovalTable;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Room and equipment approval: states, decisions, history, reset and the queue (ADR-0056). */
#[CoversClass(ApprovalTable::class)]
#[CoversClass(ApprovalLedger::class)]
#[CoversClass(BookingTable::class)]
#[CoversClass(ApprovalRefusal::class)]
#[CoversClass(ApprovalRecord::class)]
#[CoversClass(ApprovalQueueEntry::class)]
#[CoversClass(ApprovalGroup::class)]
#[CoversClass(ApprovalProblem::class)]
#[UsesClass(ApprovalRules::class)]
final class ApprovalsTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private Approvals $approvals;

    private Permissions $permissions;

    /** Creates and edits every booking. */
    private int $editor;

    /** Approves rooms in St. Martin and equipment everywhere. */
    private int $approver;

    private int $martin;

    private int $paul;

    private int $anna;

    /** Needs approval, one buffer day before and after. */
    private int $saal;

    /** Needs no approval. */
    private int $foyer;

    /** Needs approval, in St. Paul. */
    private int $kirche;

    /** Needs approval. */
    private int $beamer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->approvals = $this->app->make(Approvals::class);
        $this->permissions = $this->app->make(Permissions::class);
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $paul = $parishes->add('St. Paul', 'STP');
        self::assertIsInt($martin);
        self::assertIsInt($paul);
        [$this->martin, $this->paul] = [$martin, $paul];
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $zentrum = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        $paulus = $catalog->addBuilding(new BuildingDetails($paul, 'Pauluskirche', 'Paulusplatz 1'));
        $group = $catalog->addGroup('Säle');
        self::assertIsInt($zentrum);
        self::assertIsInt($paulus);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($zentrum, $group, 'STM-SAAL', 'Saal', 1, 1, null, true));
        $foyer = $catalog->addRoom(new RoomDetails($zentrum, $group, 'STM-FOY', 'Foyer'));
        $kirche = $catalog->addRoom(new RoomDetails($paulus, $group, 'STP-KI', 'Kirche', 0, 0, null, true));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer', null, null, true));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($kirche);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->kirche, $this->beamer] = [$saal, $foyer, $kirche, $beamer];
        $this->editor = AccountFactory::new()->create()->id;
        $this->permissions->replace($this->editor, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::MaintainResources)]);
        $this->approver = AccountFactory::new()->create()->id;
        $this->permissions->replace($this->approver, [new Grant(Permission::ApproveRooms, [$martin]), new Grant(Permission::ApproveEquipment)]);
    }

    /** @param array<string, mixed> $changes */
    private function event(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20 19:00',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ]);
    }

    /** Saves a new booking, confirming its warnings. */
    private function saved(BookingDraft $draft): int
    {
        $id = $this->bookings->create($draft, $this->editor);
        if ($id instanceof BookingProblems) {
            $id = $this->bookings->create(new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn ($w): string => $w->key(), $id->warnings)]), $this->editor);
        }
        self::assertIsInt($id);

        return $id;
    }

    /** Saves a booking again, confirming its warnings. */
    private function resaved(int $id, BookingDraft $draft): void
    {
        $problems = $this->bookings->update($id, $draft, $this->editor);
        if ($problems instanceof BookingProblems) {
            $problems = $this->bookings->update($id, new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn ($w): string => $w->key(), $problems->warnings)]), $this->editor);
        }
        self::assertNull($problems);
    }

    private function booking(int $id): Booking
    {
        $booking = $this->bookings->find($id);
        self::assertNotNull($booking);

        return $booking;
    }

    /** @return array{ApprovalState, ApprovalState} */
    private function states(int $id): array
    {
        $booking = $this->booking($id);

        return [$booking->roomApproval, $booking->equipmentApproval];
    }

    #[Requirement('FR-BKG-020')]
    #[Requirement('FR-BKG-019')]
    public function test_a_new_booking_needs_the_approvals_its_resources_ask_for(): void
    {
        $both = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $foyer = $this->saved($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer]]));
        $blocked = $this->saved(new BookingDraft(...[
            'kind' => BookingKind::BlockedPeriod,
            'title' => 'Renovation',
            'start' => '2027-01-10 08:00',
            'end' => '2027-01-12 18:00',
            'blockReason' => $this->catalogId(BlockReason::Renovation),
            'rooms' => [$this->saal],
            'equipment' => [$this->beamer],
        ]));

        self::assertSame([ApprovalState::NotApproved, ApprovalState::NotApproved], $this->states($both));
        self::assertSame([ApprovalState::NotRequired, ApprovalState::NotRequired], $this->states($foyer), 'A booking with no equipment needs no equipment approval.');
        self::assertSame([ApprovalState::NotRequired, ApprovalState::NotRequired], $this->states($blocked), 'A blocked period is never approved.');
        self::assertSame([], $this->approvals->history($both), 'A new booking has no decisions yet.');
    }

    #[Requirement('FR-BKG-018')]
    #[Requirement('FR-BKG-019')]
    #[Requirement('FR-BKG-023')]
    public function test_an_approver_decides_each_group_on_its_own_and_every_decision_is_kept(): void
    {
        $id = $this->saved($this->event(['equipment' => [$this->beamer]]));

        self::assertNull($this->approvals->decide($id, ApprovalGroup::Rooms, true, "  Schlüssel beim Sigristen.\r\n ", $this->approver));
        self::assertSame([ApprovalState::Approved, ApprovalState::NotApproved], $this->states($id), 'The equipment approval stays.');
        self::assertNull($this->approvals->decide($id, ApprovalGroup::Equipment, false, null, $this->approver));
        self::assertNull($this->approvals->decide($id, ApprovalGroup::Equipment, true, '', $this->approver));
        self::assertSame([ApprovalState::Approved, ApprovalState::Approved], $this->states($id));

        $history = $this->approvals->history($id);
        $at = new DateTimeImmutable('2026-12-06 09:00:00 UTC');
        self::assertEquals([
            new ApprovalRecord(ApprovalGroup::Rooms, ApprovalState::Approved, ApprovalCause::Decision, $this->approver, $at, 'Schlüssel beim Sigristen.'),
            new ApprovalRecord(ApprovalGroup::Equipment, ApprovalState::NotApproved, ApprovalCause::Decision, $this->approver, $at),
            new ApprovalRecord(ApprovalGroup::Equipment, ApprovalState::Approved, ApprovalCause::Decision, $this->approver, $at),
        ], $history);
        self::assertSame([$this->approver, '2026-12-06 09:00:00'], [
            DB::table('bookings')->where('id', $id)->value('room_approval_by'),
            DB::table('bookings')->where('id', $id)->value('room_approval_at'),
        ]);
        $audit = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.approval-decided'), 1, 10)->records;
        self::assertCount(3, $audit);
        self::assertSame([(string) $id, ['rooms' => 'not_approved'], ['rooms' => 'approved']], [$audit[2]->subjectId, $audit[2]->before, $audit[2]->after]);
    }

    #[Requirement('FR-BKG-018')]
    #[Requirement('FR-BKG-019')]
    public function test_approval_needs_its_own_permission_for_the_parish_of_every_room_that_needs_it(): void
    {
        $martin = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $both = $this->saved($this->event(['title' => 'Ökumenisch', 'start' => '2026-12-27 17:00', 'end' => '2026-12-27 19:00', 'rooms' => [$this->saal, $this->kirche], 'parishes' => [$this->martin, $this->paul]]));
        $parishOnly = AccountFactory::new()->create()->id;
        $this->permissions->replace($parishOnly, [new Grant(Permission::ApproveEquipment, [$this->martin]), new Grant(Permission::ApproveRooms, [$this->martin, $this->paul])]);

        self::assertEquals(new ApprovalRefusal(ApprovalProblem::NotPermitted), $this->approvals->decide($martin, ApprovalGroup::Rooms, true, null, $this->editor), 'Editing bookings is not approving them.');
        self::assertEquals(new ApprovalRefusal(ApprovalProblem::NotPermitted), $this->approvals->decide($both, ApprovalGroup::Rooms, true, null, $this->approver), 'One room is in a parish the grant does not reach.');
        self::assertEquals(new ApprovalRefusal(ApprovalProblem::NotPermitted), $this->approvals->decide($martin, ApprovalGroup::Equipment, true, null, $parishOnly), 'Equipment needs a grant for the whole tenant.');
        self::assertTrue($this->approvals->mayDecide($this->booking($both), ApprovalGroup::Rooms, $parishOnly));
        self::assertFalse($this->approvals->mayDecide($this->booking($martin), ApprovalGroup::Equipment, $parishOnly));
        self::assertTrue($this->approvals->mayDecide($this->booking($martin), ApprovalGroup::Equipment, $this->approver));
        self::assertSame([ApprovalState::NotApproved, ApprovalState::NotApproved], $this->states($martin));
        self::assertNull($this->approvals->decide($both, ApprovalGroup::Rooms, true, null, $parishOnly));
        self::assertTrue($this->approvals->mayApprove($parishOnly));
        self::assertTrue($this->approvals->mayApprove($this->approver));
        self::assertFalse($this->approvals->mayApprove($this->editor));
    }

    #[Requirement('FR-BKG-020')]
    #[Requirement('FR-BKG-021')]
    public function test_approval_over_a_soft_conflict_or_a_tight_turnaround_records_it(): void
    {
        $concert = $this->saved($this->event());
        $probe = $this->saved($this->event(['title' => 'Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 20:00', 'status' => EventStatus::Planned]));
        $next = $this->saved($this->event(['title' => 'Gottesdienst', 'start' => '2026-12-21 10:00', 'end' => '2026-12-21 11:00']));

        self::assertNull($this->approvals->decide($probe, ApprovalGroup::Rooms, true, null, $this->approver));
        self::assertNull($this->approvals->decide($next, ApprovalGroup::Rooms, true, null, $this->approver));
        self::assertNull($this->approvals->decide($concert, ApprovalGroup::Rooms, true, null, $this->approver));

        self::assertSame(ApprovalState::ApprovedWithConflict, $this->booking($probe)->roomApproval);
        self::assertSame(ApprovalState::ApprovedWithTightTurnaround, $this->booking($next)->roomApproval);
        self::assertSame(ApprovalState::ApprovedWithConflict, $this->booking($concert)->roomApproval, 'The soft conflict counts before the tight turnaround.');
    }

    #[Requirement('FR-BKG-021')]
    public function test_approval_is_refused_while_a_hard_conflict_exists_and_the_queue_shows_it(): void
    {
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $other = $this->saved($this->event(['title' => 'Chorprobe', 'rooms' => [$this->foyer]]));
        // A conflict that the guard would refuse today, as data written before it or by hand leaves it.
        DB::table('booking_rooms')->insert(['booking_id' => $other, 'room_id' => $this->saal]);

        $refusal = $this->approvals->decide($concert, ApprovalGroup::Rooms, true, null, $this->approver);

        self::assertEquals(new ApprovalRefusal(ApprovalProblem::Conflict, [new HardConflict(ResourceKind::Room, $this->saal, $other)]), $refusal);
        self::assertSame(ApprovalState::NotApproved, $this->booking($concert)->roomApproval);
        self::assertSame([], $this->approvals->history($concert));
        self::assertNull($this->approvals->decide($concert, ApprovalGroup::Equipment, true, null, $this->approver), 'The equipment is free.');
        self::assertNull($this->approvals->decide($concert, ApprovalGroup::Rooms, false, 'Doppelt belegt.', $this->approver), 'Withholding is always possible.');

        $queue = $this->approvals->queue($this->approver);
        self::assertSame([$concert], array_map(static fn (ApprovalQueueEntry $entry): int => $entry->booking->id, $queue));
        self::assertSame([ApprovalGroup::Rooms], $queue[0]->groups);
        self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $other)], $queue[0]->conflicts);
    }

    #[Requirement('FR-BKG-021')]
    public function test_the_queue_lists_what_the_account_may_decide(): void
    {
        $saal = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $kirche = $this->saved($this->event(['title' => 'Vesper', 'rooms' => [$this->kirche], 'parishes' => [$this->paul]]));
        $this->saved($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer], 'start' => '2026-12-21 17:00', 'end' => '2026-12-21 18:00']));
        $deleted = $this->saved($this->event(['title' => 'Irrtum', 'start' => '2026-12-28 17:00', 'end' => '2026-12-28 19:00']));
        $this->bookings->delete($deleted, $this->editor);
        $kircheOnly = AccountFactory::new()->create()->id;
        $this->permissions->replace($kircheOnly, [new Grant(Permission::ApproveRooms, [$this->paul])]);

        $entries = static fn (array $queue): array => array_map(static fn (ApprovalQueueEntry $entry): array => [$entry->booking->id, $entry->groups], $queue);
        self::assertSame([[$saal, [ApprovalGroup::Rooms, ApprovalGroup::Equipment]]], $entries($this->approvals->queue($this->approver)));
        self::assertSame([[$kirche, [ApprovalGroup::Rooms]]], $entries($this->approvals->queue($kircheOnly)));
        self::assertSame([], $this->approvals->queue($this->editor));

        $this->approvals->decide($saal, ApprovalGroup::Rooms, true, null, $this->approver);
        self::assertSame([[$saal, [ApprovalGroup::Equipment]]], $entries($this->approvals->queue($this->approver)));
    }

    #[Requirement('FR-BKG-039')]
    #[Requirement('FR-BKG-023')]
    public function test_a_change_of_span_or_resources_resets_the_approval_it_touches(): void
    {
        $id = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $this->approvals->decide($id, ApprovalGroup::Rooms, true, null, $this->approver);
        $this->approvals->decide($id, ApprovalGroup::Equipment, true, null, $this->approver);

        $this->resaved($id, $this->event(['equipment' => [$this->beamer], 'title' => 'Weihnachtskonzert', 'description' => 'Mit Chor.', 'status' => EventStatus::Planned]));
        self::assertSame([ApprovalState::Approved, ApprovalState::Approved], $this->states($id), 'Text and status leave both approvals.');

        $this->resaved($id, $this->event(['equipment' => [], 'title' => 'Weihnachtskonzert']));
        self::assertSame([ApprovalState::Approved, ApprovalState::NotRequired], $this->states($id), 'Without equipment, none needs approval.');

        $this->resaved($id, $this->event(['equipment' => [$this->beamer], 'title' => 'Weihnachtskonzert']));
        self::assertSame([ApprovalState::Approved, ApprovalState::NotApproved], $this->states($id), 'Equipment again needs approval; the rooms keep theirs.');

        $this->resaved($id, $this->event(['equipment' => [$this->beamer], 'title' => 'Weihnachtskonzert', 'start' => '2026-12-20 16:00', 'end' => '2026-12-20 19:00']));
        self::assertSame([ApprovalState::NotApproved, ApprovalState::NotApproved], $this->states($id));

        $this->approvals->decide($id, ApprovalGroup::Rooms, true, null, $this->approver);
        $this->resaved($id, $this->event(['equipment' => [$this->beamer], 'title' => 'Weihnachtskonzert', 'start' => '2026-12-20 16:00', 'end' => '2026-12-20 19:00', 'rooms' => [$this->saal, $this->foyer]]));
        self::assertSame([ApprovalState::NotApproved, ApprovalState::NotApproved], $this->states($id), 'Another room resets the room approval.');

        $this->resaved($id, $this->event(['equipment' => [$this->beamer], 'title' => 'Weihnachtskonzert', 'start' => '2026-12-20 16:00', 'end' => '2026-12-20 19:00', 'rooms' => [$this->foyer]]));
        self::assertSame([ApprovalState::NotRequired, ApprovalState::NotApproved], $this->states($id));

        $changes = array_map(static fn (ApprovalRecord $record): array => [$record->group, $record->state, $record->cause, $record->changed], $this->approvals->history($id));
        self::assertSame([
            [ApprovalGroup::Rooms, ApprovalState::Approved, ApprovalCause::Decision, []],
            [ApprovalGroup::Equipment, ApprovalState::Approved, ApprovalCause::Decision, []],
            [ApprovalGroup::Equipment, ApprovalState::NotRequired, ApprovalCause::Requirement, []],
            [ApprovalGroup::Equipment, ApprovalState::NotApproved, ApprovalCause::Requirement, []],
            [ApprovalGroup::Rooms, ApprovalState::NotApproved, ApprovalCause::Reset, ['start']],
            [ApprovalGroup::Rooms, ApprovalState::Approved, ApprovalCause::Decision, []],
            [ApprovalGroup::Rooms, ApprovalState::NotApproved, ApprovalCause::Reset, ['rooms']],
            [ApprovalGroup::Rooms, ApprovalState::NotRequired, ApprovalCause::Requirement, []],
        ], $changes);
        $resets = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.approval-reset'), 1, 10)->records;
        self::assertCount(5, $resets);
        self::assertSame(['rooms' => 'not_approved', 'changed' => 'start'], $resets[2]->after);
    }

    #[Requirement('FR-BKG-023')]
    #[Requirement('FR-BKG-020')]
    public function test_a_decision_is_refused_where_there_is_nothing_to_decide_or_the_remark_is_too_long(): void
    {
        $id = $this->saved($this->event());
        $deleted = $this->saved($this->event(['title' => 'Irrtum', 'start' => '2026-12-28 17:00', 'end' => '2026-12-28 19:00']));
        $this->bookings->delete($deleted, $this->editor);

        self::assertEquals(new ApprovalRefusal(ApprovalProblem::NotRequired), $this->approvals->decide($id, ApprovalGroup::Equipment, true, null, $this->approver));
        self::assertEquals(new ApprovalRefusal(ApprovalProblem::Deleted), $this->approvals->decide($deleted, ApprovalGroup::Rooms, true, null, $this->approver));
        self::assertFalse($this->approvals->mayDecide($this->booking($deleted), ApprovalGroup::Rooms, $this->approver));
        self::assertEquals(new ApprovalRefusal(ApprovalProblem::RemarkTooLong), $this->approvals->decide($id, ApprovalGroup::Rooms, true, str_repeat('a', Approvals::REMARK_LENGTH + 1), $this->approver));
        self::assertNull($this->approvals->decide($id, ApprovalGroup::Rooms, true, str_repeat('a', Approvals::REMARK_LENGTH), $this->approver));
        self::assertSame('bookings.approval.problem.conflict', ApprovalProblem::Conflict->message());
        $this->expectException(\InvalidArgumentException::class);
        $this->approvals->decide(999999, ApprovalGroup::Rooms, true, null, $this->approver);
    }

    #[Requirement('FR-BKG-018')]
    public function test_the_migration_gives_every_approver_both_new_permissions_with_the_same_parishes(): void
    {
        $whole = AccountFactory::new()->create()->id;
        $parish = AccountFactory::new()->create()->id;
        foreach ([[$whole, []], [$parish, [$this->martin, $this->paul]]] as [$account, $parishes]) {
            DB::table('account_permissions')->where('account_id', $account)->delete();
            $grant = DB::table('account_permissions')->insertGetId(['account_id' => $account, 'permission' => 'resources.approve']);
            foreach ($parishes as $id) {
                DB::table('account_permission_parishes')->insert(['account_permission_id' => $grant, 'parish_id' => $id]);
            }
        }
        $migration = require base_path('database/migrations/tenant/2026_12_19_000001_split_the_approval_permission.php');

        $migration->up();

        self::assertEquals([new Grant(Permission::ApproveRooms), new Grant(Permission::ApproveEquipment)], $this->permissions->grantsOf($whole));
        self::assertEquals([new Grant(Permission::ApproveRooms, [$this->martin, $this->paul]), new Grant(Permission::ApproveEquipment, [$this->martin, $this->paul])], $this->permissions->grantsOf($parish));
        self::assertEquals([new Grant(Permission::ApproveRooms, [$this->martin]), new Grant(Permission::ApproveEquipment)], $this->permissions->grantsOf($this->approver), 'Grants of the new keys stay as they are.');

        $migration->down();
        self::assertSame(['resources.approve'], DB::table('account_permissions')->where('account_id', $parish)->pluck('permission')->all());
    }
}
