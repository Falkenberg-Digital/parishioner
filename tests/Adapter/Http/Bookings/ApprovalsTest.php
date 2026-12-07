<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Bookings\ApprovalsController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Bookings\ConflictText;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use IntlDateFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The approval queue, the approval decision and the approvals on the booking pages (ADR-0056). */
#[CoversClass(ApprovalsController::class)]
#[CoversClass(BookingsController::class)]
#[CoversClass(ConflictText::class)]
final class ApprovalsTest extends TestCase
{
    use TenantDatabases;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $beamer;

    private Account $editor;

    private Account $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 0, 0, null, true));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer', null, null, true));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->beamer] = [$saal, $foyer, $beamer];
        $this->editor = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $this->approver = $this->account([new Grant(Permission::ApproveRooms, [$martin]), new Grant(Permission::ApproveEquipment)], $this->app->make(People::class)->register('Beat', 'Sigrist', null));
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, ?int $person = null): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create($person === null ? [] : ['person_id' => $person]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @param array<string, mixed> $changes */
    private function booking(array $changes = []): int
    {
        $id = $this->app->make(Bookings::class)->create(new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20 19:00',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            'equipment' => [$this->beamer],
            ...$changes,
        ]), $this->editor->id);
        self::assertIsInt($id);

        return $id;
    }

    #[Requirement('FR-BKG-018')]
    #[Requirement('FR-BKG-023')]
    public function test_an_approver_decides_with_a_remark_and_everyone_who_sees_the_booking_reads_it(): void
    {
        $id = $this->booking();

        $this->actingAs($this->approver)->from("/bookings/{$id}")
            ->post("/bookings/{$id}/approvals/rooms", ['decision' => 'approve', 'remark' => 'Schlüssel beim Sigristen.'])
            ->assertRedirect("/bookings/{$id}");
        $this->actingAs($this->approver)->post("/bookings/{$id}/approvals/equipment", ['decision' => 'withhold']);

        $this->actingAs($this->editor)->get("/bookings/{$id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Booking')
            ->where('approvals.groups', [
                ['group' => 'rooms', 'state' => 'approved', 'mayDecide' => false],
                ['group' => 'equipment', 'state' => 'not_approved', 'mayDecide' => false],
            ])
            ->where('approvals.history.0.group', 'equipment')
            ->where('approvals.history.0.state', 'not_approved')
            ->where('approvals.history.1.group', 'rooms')
            ->where('approvals.history.1.state', 'approved')
            ->where('approvals.history.1.cause', 'decision')
            ->where('approvals.history.1.changed', [])
            ->where('approvals.history.1.remark', 'Schlüssel beim Sigristen.')
            ->where('approvals.history.1.by', 'Beat Sigrist')
            ->whereType('approvals.history.1.at', 'integer')
            ->where('approvals.remarkLength', 1000));
        $this->actingAs($this->approver)->get("/bookings/{$id}")->assertInertia(fn (Assert $page) => $page
            ->where('approvals.groups.0.mayDecide', true)
            ->where('approvals.groups.1.mayDecide', true));
        $this->actingAs($this->approver)->get(route('search.advanced', ['c' => [['a' => 'title', 'o' => 'is_not_empty']], 'cols' => 'room_approval_state,equipment_approval_state']))->assertInertia(fn (Assert $page) => $page
            ->where('result.bookings.0.cells.0', ['t' => 'approval', 'v' => 'approved'])
            ->where('result.bookings.0.cells.1', ['t' => 'approval', 'v' => 'not_approved']));
    }

    #[Requirement('FR-BKG-018')]
    #[Requirement('FR-BKG-021')]
    public function test_a_refused_decision_says_why_and_a_missing_permission_is_forbidden(): void
    {
        $id = $this->booking();
        $other = $this->booking(['title' => 'Chorprobe', 'rooms' => [$this->foyer], 'equipment' => []]);
        DB::table('booking_rooms')->insert(['booking_id' => $other, 'room_id' => $this->saal]);
        $time = new IntlDateFormatter('en', IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, 'Europe/Zurich');

        $this->actingAs($this->editor)->post("/bookings/{$id}/approvals/rooms", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->approver)->from("/bookings/{$id}")
            ->post("/bookings/{$id}/approvals/rooms", ['decision' => 'approve'])
            ->assertSessionHasErrors(['approval_rooms' => 'Approval is not possible while a conflict exists. “Saal” is already booked by “Chorprobe” ('.$time->format(new DateTimeImmutable('2026-12-20 16:00 UTC')).' to '.$time->format(new DateTimeImmutable('2026-12-20 18:00 UTC')).').']);
        $this->actingAs($this->approver)->post("/bookings/{$id}/approvals/rooms", ['decision' => 'withhold', 'remark' => str_repeat('a', 1001)])
            ->assertSessionHasErrors(['approval_rooms' => 'The remark may have at most 1,000 characters.']);
        $this->actingAs($this->approver)->post("/bookings/{$id}/approvals/rooms", ['decision' => 'maybe'])->assertSessionHasErrors('decision');
        $this->actingAs($this->approver)->post("/bookings/{$other}/approvals/equipment", ['decision' => 'approve'])
            ->assertSessionHasErrors(['approval_equipment' => 'This booking needs no such approval.']);
        $this->actingAs($this->approver)->post('/bookings/999999/approvals/rooms', ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($this->approver)->post("/bookings/{$id}/approvals/other", ['decision' => 'approve'])->assertNotFound();
    }

    #[Requirement('FR-BKG-021')]
    public function test_the_queue_lists_the_bookings_waiting_for_the_approver_with_their_conflicts(): void
    {
        $id = $this->booking();
        $other = $this->booking(['title' => 'Chorprobe', 'rooms' => [$this->foyer], 'equipment' => []]);
        DB::table('booking_rooms')->insert(['booking_id' => $other, 'room_id' => $this->saal]);

        $this->actingAs($this->editor)->get('/approvals')->assertForbidden();
        $this->actingAs($this->approver)->get('/approvals')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Approvals')
            ->has('entries', 1)
            ->where('entries.0.id', $id)
            ->where('entries.0.rooms', ['STM-SAAL'])
            ->where('entries.0.equipment', ['Beamer'])
            ->where('entries.0.groups', ['rooms', 'equipment'])
            ->where('entries.0.roomApproval', 'not_approved')
            ->where('entries.0.equipmentApproval', 'not_approved')
            ->has('entries.0.conflicts', 1));
    }
}
