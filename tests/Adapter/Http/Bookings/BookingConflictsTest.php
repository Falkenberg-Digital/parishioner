<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Administration\ConflictSettingsController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Bookings\BookingFilter;
use App\Adapters\Http\Bookings\BookingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The conflicts of a booking on its page, in the list filter and in the tenant's settings (ADR-0069). */
#[CoversClass(BookingsController::class)]
#[CoversClass(BookingFilter::class)]
#[CoversClass(ConflictSettingsController::class)]
#[CoversClass(RegionalSettingsController::class)]
final class BookingConflictsTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $beamer;

    private Account $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', 'anna.muster@example.ch');
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 0, 0, null, true));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($beamer);
        [$this->saal, $this->beamer] = [$saal, $beamer];
        $this->editor = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::ApproveRooms)]);
    }

    /** Moves the clock every service already holds forward to an instant. */
    private function at(string $instant): void
    {
        $this->clock->advance($this->clock->now()->diff(new DateTimeImmutable("{$instant} UTC")));
        // A session that was idle that long has ended; the next request signs in again.
        $this->flushSession();
    }

    /** @param list<Grant> $grants */
    private function account(array $grants): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @return array<string, mixed> */
    private function draft(): array
    {
        return [
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20 19:00',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
        ];
    }

    /** @param array<string, mixed> $changes */
    private function booking(array $changes = []): int
    {
        $draft = [...$this->draft(), ...$changes];
        $bookings = $this->app->make(Bookings::class);
        $id = $bookings->create(new BookingDraft(...$draft), $this->editor->id);
        if (! is_int($id)) {
            $id = $bookings->create(new BookingDraft(...[...$draft, 'confirmed' => array_map(static fn ($warning): string => $warning->key(), $id->warnings)]), $this->editor->id);
        }
        self::assertIsInt($id);

        return $id;
    }

    /** @param array<string, mixed> $changes */
    private function probe(array $changes = []): int
    {
        return $this->booking(['title' => 'Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 20:00', 'status' => EventStatus::Planned, ...$changes]);
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<string> the titles the filtered list shows
     */
    private function titles(array $filter): array
    {
        $titles = [];
        $this->actingAs($this->editor)->get(route('bookings.index', $filter))->assertOk()->assertInertia(function (Assert $page) use (&$titles): void {
            $props = $page->toArray()['props'];
            $titles = array_column(is_array($props['bookings'] ?? null) ? $props['bookings'] : [], 'title');
        });
        sort($titles);

        return $titles;
    }

    #[Requirement('FR-BKG-034')]
    #[Requirement('FR-BKG-035')]
    public function test_both_bookings_list_the_conflict_with_the_resource_the_span_and_the_other_booking(): void
    {
        $concert = $this->booking();
        $this->actingAs($this->editor)->get(route('bookings.show', $concert))->assertInertia(fn (Assert $page) => $page->where('conflicts', []));

        $this->at('2026-12-07 10:00:00');
        $probe = $this->probe();
        $stored = $this->app->make(Bookings::class)->find($probe);
        $other = $this->app->make(Bookings::class)->find($concert);
        self::assertNotNull($stored);
        self::assertNotNull($other);

        $this->actingAs($this->account([new Grant(Permission::CreateBookings)]))->get(route('bookings.show', $probe))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('conflicts', 1)
            ->where('conflicts.0.type', 'soft')
            ->where('conflicts.0.resource', 'STM-SAAL')
            ->where('conflicts.0.other', ['id' => $concert, 'title' => 'Adventskonzert'])
            ->where('conflicts.0.from', $stored->startsAt->getTimestamp())
            ->where('conflicts.0.until', $other->endsAt->getTimestamp())
            ->where('conflicts.0.detectedAt', (new DateTimeImmutable('2026-12-07 10:00:00 UTC'))->getTimestamp())
            ->where('conflicts.0.resolvedAt', null)
            ->where('conflicts.0.resolution', null)
            ->where('conflicts.0.through', null)
            ->missing('conflicts.0.organizer'));
        $this->actingAs($this->editor)->get(route('bookings.show', $concert))->assertInertia(fn (Assert $page) => $page
            ->has('conflicts', 1)
            ->where('conflicts.0.other', ['id' => $probe, 'title' => 'Probe']));

        $this->at('2026-12-08 11:00:00');
        $this->actingAs($this->editor)->delete(route('bookings.destroy', $probe), ['confirm' => '1'])->assertSessionHasNoErrors();

        $this->get(route('bookings.show', $concert))->assertInertia(fn (Assert $page) => $page
            ->has('conflicts', 1)
            ->where('conflicts.0.resolvedAt', (new DateTimeImmutable('2026-12-08 11:00:00 UTC'))->getTimestamp())
            ->where('conflicts.0.resolution', 'deleted')
            ->where('conflicts.0.through', 'other'));
        $this->get(route('bookings.show', $probe))->assertInertia(fn (Assert $page) => $page->where('conflicts.0.through', 'this'));
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-017')]
    public function test_the_list_finds_bookings_by_the_conflicts_of_their_rooms_and_equipment(): void
    {
        $this->booking(['equipment' => [$this->beamer]]);
        $probe = $this->probe();
        $this->booking(['title' => 'Vortrag', 'start' => '2026-12-22 19:00', 'end' => '2026-12-22 20:00', 'equipment' => [$this->beamer]]);
        $this->probe(['title' => 'Filmabend', 'start' => '2026-12-22 19:30', 'end' => '2026-12-22 21:00', 'rooms' => [], 'equipment' => [$this->beamer]]);
        $this->booking(['title' => 'Krippenspiel', 'start' => '2027-01-10 10:00', 'end' => '2027-01-10 11:00']);

        $this->actingAs($this->editor)->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page
            ->has('criteria', 11)
            ->where('criteria.9.name', 'room_conflicts')
            ->where('criteria.9.kinds', ['event', 'rental', 'blocked_period'])
            ->where('criteria.9.options', [['value' => 'open', 'label' => __('bookings.filter.conflicts.open')], ['value' => 'resolved', 'label' => __('bookings.filter.conflicts.resolved')]])
            ->where('criteria.10.name', 'equipment_conflicts')
            ->where('criteria.10.options.1.value', 'resolved'));
        self::assertSame(['Adventskonzert', 'Probe'], $this->titles(['room_conflicts' => ['open']]));
        self::assertSame(['Filmabend', 'Vortrag'], $this->titles(['equipment_conflicts' => ['open']]));
        self::assertSame([], $this->titles(['room_conflicts' => ['resolved']]));
        self::assertSame([], $this->titles(['room_conflicts' => ['open'], 'equipment_conflicts' => ['open']]));
        $this->get(route('bookings.index', ['room_conflicts' => ['gone']]))->assertBadRequest();

        $this->delete(route('bookings.destroy', $probe), ['confirm' => '1'])->assertSessionHasNoErrors();

        self::assertSame([], $this->titles(['room_conflicts' => ['open']]));
        self::assertSame(['Adventskonzert'], $this->titles(['room_conflicts' => ['resolved']]), 'A deleted booking is not in the list.');
        self::assertSame(['Adventskonzert'], $this->titles(['room_conflicts' => ['open', 'resolved'], 'booking_kind' => ['event']]));
    }

    #[Requirement('FR-BKG-035')]
    public function test_an_administrator_sets_the_period_in_which_a_resolved_conflict_is_found(): void
    {
        $this->booking();
        $probe = $this->probe();
        $this->actingAs($this->editor)->delete(route('bookings.destroy', $probe), ['confirm' => '1']);
        $admin = $this->account([new Grant(Permission::AdministerTenant)]);

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('conflicts', ['periodDays' => 365, 'range' => [1, 3650]]));
        $this->put(route('admin.settings.conflicts'), ['period_days' => 0])->assertSessionHasErrors('period_days');
        $this->put(route('admin.settings.conflicts'), ['period_days' => 3651])->assertSessionHasErrors('period_days');
        $this->put(route('admin.settings.conflicts'), ['period_days' => 'bald'])->assertSessionHasErrors('period_days');
        $this->put(route('admin.settings.conflicts'), [])->assertSessionHasErrors('period_days');
        self::assertSame(365, $this->app->make(BookingConflicts::class)->period());

        $this->put(route('admin.settings.conflicts'), ['period_days' => '14'])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));

        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('conflicts.periodDays', 14));
        self::assertSame(['Adventskonzert'], $this->titles(['room_conflicts' => ['resolved']]));
        $this->at('2026-12-21 09:00:00');
        self::assertSame([], $this->titles(['room_conflicts' => ['resolved']]));

        $this->actingAs($this->editor)->put(route('admin.settings.conflicts'), ['period_days' => 30])->assertForbidden();
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-021')]
    public function test_the_approval_history_states_that_the_approval_refers_to_a_resolved_conflict(): void
    {
        $concert = $this->booking();
        $probe = $this->probe();
        $this->actingAs($this->editor)->delete(route('bookings.destroy', $probe), ['confirm' => '1']);

        $this->post(route('bookings.approvals.decide', [$concert, 'rooms']), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->get(route('bookings.show', $concert))->assertInertia(fn (Assert $page) => $page
            ->where('approvals.history.0.state', 'approved')
            ->has('approvals.history', 1)
            ->where('approvals.history.0.refers', trans_choice('bookings.approval.refers', 1, ['count' => 1])));
    }
}
