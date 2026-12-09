<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Administration\PublishingSettingsController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Interfaces\PublicWeb\PublishedFields;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\WebPublication;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Print channels and advertising channels on a booking, the website publication state on its detail
 * view and the tenant's rule of room approval before web publication (ADR-0098 items 3, 9 and 10).
 */
#[CoversClass(BookingsController::class)]
#[CoversClass(PublishingSettingsController::class)]
#[CoversClass(RegionalSettingsController::class)]
final class BookingChannelsTest extends TestCase
{
    use TenantDatabases;

    private int $martin;

    private int $anna;

    private int $kirche;

    private int $area;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', 'anna@example.ch');
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Kirche', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Kirche');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $kirche = $catalog->addRoom(new RoomDetails($building, $group, 'STM-KIR', 'Kirche', approvalRequired: true));
        self::assertIsInt($kirche);
        $this->kirche = $kirche;
        $area = $this->catalogs()->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->area = $area;
    }

    private function catalogs(): BookingCatalogs
    {
        return $this->app->make(BookingCatalogs::class);
    }

    private function channel(CatalogKind $kind, string $name): int
    {
        $id = $this->catalogs()->addEntry($kind, $name);
        self::assertIsInt($id);

        return $id;
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, ?int $person = null): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create($person === null ? [] : ['person_id' => $person]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function organizer(): Account
    {
        return $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)], $this->anna);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'kind' => 'event',
            'title' => 'Firmgottesdienst',
            'start' => '2027-05-16T10:00',
            'end' => '2027-05-16T11:30',
            'status' => 'planned',
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            ...$changes,
        ];
    }

    private function last(): int
    {
        $all = $this->app->make(Bookings::class)->all();

        return $all[array_key_last($all)]->id;
    }

    #[Requirement('FR-EVT-020')]
    #[Requirement('FR-PUB-052')]
    #[Requirement('FR-PUB-058')]
    public function test_the_form_offers_the_active_channels_and_the_booking_shows_the_chosen_ones(): void
    {
        $bulletin = $this->channel(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $letter = $this->channel(CatalogKind::PrintChannel, 'Wochenbrief');
        $poster = $this->channel(CatalogKind::AdvertisingChannel, 'Plakat');
        $this->actingAs($this->organizer());

        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page
            ->where('printChannels', [['id' => $bulletin, 'name' => 'Pfarreiblatt'], ['id' => $letter, 'name' => 'Wochenbrief']])
            ->where('advertisingChannels', [['id' => $poster, 'name' => 'Plakat']]));

        $this->post(route('bookings.store'), $this->form(['print_channels' => [$letter, $bulletin], 'advertising_channels' => [$poster]]))->assertSessionHasNoErrors();
        $id = $this->last();
        $booking = $this->app->make(Bookings::class)->find($id);
        self::assertSame([[$bulletin, $letter], [$poster]], [$booking?->printChannels, $booking?->advertisingChannels]);
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.printChannels', ['Pfarreiblatt', 'Wochenbrief'])
            ->where('booking.advertisingChannels', ['Plakat'])
            ->where('booking.webPublication', 'not_flagged'));

        // A deactivated channel stays on the booking that holds it and is offered for nothing new (FR-PUB-052 criterion 3).
        self::assertNull($this->catalogs()->setActive(CatalogKind::PrintChannel, $letter, false));
        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->has('printChannels', 1));
        $this->get(route('bookings.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->has('printChannels', 2)
            ->where('booking.print_channels', [$bulletin, $letter])
            ->where('booking.advertising_channels', [$poster]));
        $this->post(route('bookings.store'), $this->form(['print_channels' => [$letter]]))
            ->assertSessionHasErrors(['print_channels' => __('bookings.problem.inactive_entry')]);
        $this->post(route('bookings.store'), $this->form(['advertising_channels' => [9999]]))
            ->assertSessionHasErrors(['advertising_channels' => __('bookings.problem.unknown_entry')]);
        $this->post(route('bookings.store'), $this->form(['print_channels' => ['x']]))->assertSessionHasErrors('print_channels.0');
    }

    #[Requirement('FR-BKG-022')]
    #[Requirement('FR-PUB-051')]
    public function test_a_save_for_the_website_names_the_rooms_that_wait_and_the_last_approval_makes_it_ready(): void
    {
        $this->actingAs($this->organizer());
        $this->post(route('bookings.store'), $this->form(['rooms' => [$this->kirche], 'publish_website' => '1', 'publication_areas' => [$this->area]]))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', __('bookings.saved_awaiting_approval', ['rooms' => 'STM-KIR']));
        $id = $this->last();
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('booking.webPublication', 'approval_outstanding'));

        $approver = $this->account([new Grant(Permission::ApproveRooms)]);
        self::assertNull($this->app->make(Approvals::class)->decide($id, ApprovalGroup::Rooms, true, null, $approver->id));
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('booking.webPublication', 'ready'));

        // Without the website flag nothing waits.
        $this->post(route('bookings.store'), $this->form(['title' => 'Probe', 'start' => '2027-05-17T10:00', 'end' => '2027-05-17T11:00', 'rooms' => [$this->kirche]]))
            ->assertInertiaFlash('toast.message', __('bookings.created'));
    }

    #[Requirement('FR-ADM-028')]
    #[Requirement('NFR-SEC-011')]
    public function test_an_administrator_turns_the_rule_off_and_it_applies_at_once(): void
    {
        $this->actingAs($this->organizer());
        $this->post(route('bookings.store'), $this->form(['rooms' => [$this->kirche], 'publish_website' => '1', 'publication_areas' => [$this->area]]));
        $id = $this->last();

        $this->put(route('admin.settings.publishing'), ['room_approval' => '0'])->assertForbidden();
        $admin = $this->account([new Grant(Permission::AdministerTenant)]);
        $this->actingAs($admin);
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('publishing.roomApproval', true));
        $this->put(route('admin.settings.publishing'), ['room_approval' => 'maybe'])->assertSessionHasErrors('room_approval');
        $this->put(route('admin.settings.publishing'), ['room_approval' => '0'])
            ->assertRedirect(route('admin.settings.edit'))->assertInertiaFlash('toast.message', __('admin.settings.saved'));

        self::assertFalse($this->app->make(WebPublication::class)->requiresRoomApproval());
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('publishing.roomApproval', false));
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('booking.webPublication', 'ready'));
        self::assertSame(1, DB::table('audit_records')->where('action', 'settings.changed')->where('subject_id', 'publishing.room_approval_required')->count(), 'The change of the setting is audited.');
    }

    #[Requirement('FR-PUB-057')]
    public function test_an_editor_sets_and_clears_the_notice_board_flag_which_lists_select_and_public_output_ignores(): void
    {
        $this->actingAs($this->organizer());
        $this->post(route('bookings.store'), $this->form(['publish_notice_board' => '1', 'publish_website' => '1', 'publication_areas' => [$this->area]]))->assertSessionHasNoErrors();
        $posted = $this->last();
        $this->post(route('bookings.store'), $this->form(['title' => 'Vesper', 'publish_website' => '1', 'publication_areas' => [$this->area]]))->assertSessionHasNoErrors();
        $plain = $this->last();
        $this->get(route('bookings.show', $posted))->assertInertia(fn (Assert $page) => $page->where('booking.publication', ['website', 'notice_board']));
        $this->get(route('bookings.edit', $posted))->assertInertia(fn (Assert $page) => $page->where('booking.publish_notice_board', true));

        // A list selects by the flag and shows it as a column.
        $list = $this->post(route('lists.store'), ['name' => 'Anschlag', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [['a' => 'notice_board', 'o' => 'is_true', 'v' => []]], 'columns' => [['a' => 'title'], ['a' => 'notice_board']]])->assertSessionHasNoErrors();
        $id = (int) basename((string) $list->headers->get('Location'));
        $this->get(route('lists.show', ['list' => $id]))->assertInertia(fn (Assert $page) => $page->where('result.total', 1));

        // Public output writes the same fields with and without the flag.
        $fields = $this->app->make(PublishedFields::class);
        $bookings = $this->app->make(Bookings::class);
        $keys = static fn (?Booking $booking): array => $booking === null ? [] : array_keys($fields->booking($booking));
        self::assertSame($keys($bookings->find($plain)), $keys($bookings->find($posted)));
        self::assertStringNotContainsString('notice', (string) json_encode($fields->booking($bookings->find($posted) ?? self::fail('gone'))));

        // An editor clears it again.
        $this->put(route('bookings.update', $posted), $this->form(['publish_website' => '1', 'publication_areas' => [$this->area]]))->assertSessionHasNoErrors();
        self::assertFalse($bookings->find($posted)?->publishNoticeBoard);
    }
}
