<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use IntlDateFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The booking pages (FR-EVT-001 to FR-EVT-039, ADR-0050 item 9, ADR-0051). */
#[CoversClass(BookingsController::class)]
#[CoversClass(AuditController::class)]
final class BookingsTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private int $martin;

    private int $baden;

    private int $anna;

    private int $saal;

    private int $foyer;

    protected function setUp(): void
    {
        parent::setUp();
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $this->martin = $martin;
        $this->baden = $baden;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', 'anna@example.ch');
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $this->saal = $saal;
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-NEB', 'Nebenraum'));
        self::assertIsInt($foyer);
        $this->foyer = $foyer;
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
            'title' => 'Adventskonzert',
            'start' => '2026-12-20T17:00',
            'end' => '2026-12-20T19:30',
            'status' => 'planned',
            'organizer' => $this->anna,
            'contact_internal_only' => '1',
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            'internal_remarks' => 'Schlüssel beim Sakristan',
            'description' => 'Mit Chor.',
            ...$changes,
        ];
    }

    private function bookings(): Bookings
    {
        return $this->app->make(Bookings::class);
    }

    /** @param array<string, mixed> $changes */
    private function stored(Account $account, array $changes = []): int
    {
        $this->actingAs($account);
        $this->post(route('bookings.store'), $this->form($changes))->assertSessionHasNoErrors();

        return $this->bookings()->all()[array_key_last($this->bookings()->all())]->id;
    }

    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-015')]
    #[Requirement('FR-BKG-008')]
    public function test_a_hard_conflict_names_the_resource_the_booking_its_time_and_a_coupling(): void
    {
        $organizer = $this->organizer();
        $this->stored($organizer, ['status' => 'confirmed']);
        $short = static fn (string $at): string => (string) (new IntlDateFormatter('en', IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, 'Europe/Zurich'))->format(new DateTimeImmutable($at));
        $time = ['booking' => 'Adventskonzert', 'from' => $short('2026-12-20 16:00 UTC'), 'until' => $short('2026-12-20 18:30 UTC')];

        $this->post(route('bookings.store'), $this->form(['title' => 'Probe', 'status' => 'confirmed', 'start' => '2026-12-20T19:00', 'end' => '2026-12-20T21:00']))
            ->assertSessionHasErrors(['rooms' => __('bookings.conflict.taken', ['resource' => 'Saal', ...$time])]);

        $catalog = $this->app->make(ResourceCatalog::class);
        $zentrum = array_values(array_filter($catalog->groups(), static fn (RoomGroupSummary $group): bool => $group->name === 'Zentrum'))[0];
        $foyer = $catalog->addRoom(new RoomDetails($catalog->buildings()[0]->id, $zentrum->id, 'STM-FOY', 'Foyer'));
        self::assertIsInt($foyer);
        self::assertIsInt($catalog->couple($this->saal, $foyer, 'Gemeinsamer Eingang'));
        $this->post(route('bookings.store'), $this->form(['title' => 'Apéro', 'status' => 'confirmed', 'rooms' => [$foyer]]))
            ->assertSessionHasErrors(['rooms' => __('bookings.conflict.coupled_reason', ['resource' => 'Foyer', 'room' => 'Saal', 'reason' => 'Gemeinsamer Eingang', ...$time])]);
        self::assertCount(1, $this->bookings()->all());
    }

    #[Requirement('FR-EVT-031')]
    #[Requirement('FR-BKG-016')]
    public function test_a_soft_conflict_is_listed_and_saved_once_the_form_confirms_it(): void
    {
        $organizer = $this->organizer();
        $concert = $this->stored($organizer, ['status' => 'confirmed']);
        $probe = $this->form(['title' => 'Probe', 'start' => '2026-12-20T18:00', 'end' => '2026-12-20T20:00']);

        $response = $this->post(route('bookings.store'), $probe)->assertSessionHasErrors(['warnings' => __('bookings.problem.unconfirmed')]);
        $flashed = $response->getSession()?->get('inertia.flash_data')['warnings'] ?? null;
        self::assertIsArray($flashed);
        self::assertSame("soft:room:{$this->saal}:{$concert}", $flashed[0]['key'] ?? null);
        self::assertStringContainsString('“Saal” is also used by “Adventskonzert”', $flashed[0]['text'] ?? '');
        self::assertCount(1, $this->bookings()->all());

        $this->post(route('bookings.store'), [...$probe, 'confirmed' => ["soft:room:{$this->saal}:{$concert}"]])->assertSessionHasNoErrors();
        self::assertCount(2, $this->bookings()->all());
    }

    #[Requirement('FR-EVT-030')]
    public function test_a_resembling_booking_is_named_with_title_start_organizer_and_rooms_and_saved_once_confirmed(): void
    {
        $first = $this->stored($this->organizer(), ['contact_internal_only' => '0']);
        $again = $this->form(['rooms' => [$this->foyer]]);

        $response = $this->post(route('bookings.store'), $again)->assertSessionHasErrors(['duplicates' => __('bookings.problem.resembles')]);
        self::assertSame([[
            'key' => "duplicate:{$first}",
            'id' => $first,
            'title' => 'Adventskonzert',
            'start' => strtotime('2026-12-20 16:00 UTC'),
            'organizer' => 'Anna Muster',
            'rooms' => ['STM-SAAL'],
        ]], $response->getSession()?->get('inertia.flash_data')['duplicates'] ?? null);
        self::assertCount(1, $this->bookings()->all(), 'Nothing is written before the confirmation.');

        $this->post(route('bookings.store'), [...$again, 'confirmed' => ["duplicate:{$first}"]])->assertSessionHasNoErrors();
        self::assertCount(2, $this->bookings()->all());
    }

    #[Requirement('FR-EVT-030')]
    public function test_the_duplicate_warning_keeps_an_organizer_marked_internal_from_those_who_may_not_see_it(): void
    {
        $first = $this->stored($this->organizer());
        $this->actingAs($this->account([new Grant(Permission::CreateBookings, [$this->martin])]));

        $response = $this->post(route('bookings.store'), $this->form(['rooms' => []]))->assertSessionHasErrors(['duplicates']);
        $flashed = $response->getSession()?->get('inertia.flash_data')['duplicates'] ?? null;
        self::assertIsArray($flashed);
        self::assertSame([$first, null], [$flashed[0]['id'] ?? null, $flashed[0]['organizer'] ?? null]);
    }

    #[Requirement('FR-EVT-001')]
    #[Requirement('FR-EVT-009')]
    #[Requirement('NFR-SEC-011')]
    public function test_every_signed_in_account_lists_the_bookings_and_only_creators_are_offered_a_new_one(): void
    {
        $this->get(route('bookings.index'))->assertRedirect(route('login'));
        $id = $this->stored($this->organizer());

        $this->actingAs($this->account([]));
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Bookings')
            ->where('mayCreate', false)
            ->where('list.chosen', false)
            ->where('result.total', 1)
            ->where('result.bookings.0.id', $id)
            ->where('result.bookings.0.title', 'Adventskonzert')
            ->where('result.bookings.0.duplicable', false));
        $this->get(route('bookings.create'))->assertForbidden();
        $this->post(route('bookings.store'), $this->form())->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::CreateBookings, [$this->baden])]));
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page->where('mayCreate', true)->where('result.bookings.0.duplicable', true));
        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/BookingForm')
            ->where('booking', null)
            ->where('kinds', ['event', 'rental'])
            ->where('statuses', ['planned', 'confirmed', 'cancelled'])
            ->where('people', fn ($people): bool => collect($people)->contains(['id' => $this->anna, 'name' => 'Anna Muster']))
            ->where('rooms.0', ['id' => $this->saal, 'name' => 'STM-SAAL Saal'])
            ->has('parishes', 2)
            ->where('limits.title', 200));
        $this->post(route('bookings.store'), $this->form())->assertSessionHasErrors(['parishes' => __('bookings.problem.not_permitted')]);
    }

    #[Requirement('FR-EVT-028')]
    #[Requirement('FR-EVT-029')]
    public function test_a_refused_save_reports_every_field_and_writes_nothing(): void
    {
        $this->actingAs($this->organizer());

        $this->post(route('bookings.store'), ['kind' => 'event', 'title' => '', 'start' => '', 'end' => 'morgen'])->assertSessionHasErrors([
            'title' => __('bookings.problem.required'),
            'start' => __('bookings.problem.required'),
            'end' => __('bookings.problem.invalid_time'),
            'organizer' => __('bookings.problem.required'),
            'parishes' => __('bookings.problem.required'),
        ]);
        $this->post(route('bookings.store'), ['kind' => 'meeting'])->assertSessionHasErrors('kind');
        $this->post(route('bookings.store'), $this->form(['status' => 'done', 'parishes' => 'STM']))->assertSessionHasErrors(['status', 'parishes']);
        self::assertSame([], $this->bookings()->all());
    }

    #[Requirement('FR-EVT-037')]
    #[Requirement('FR-EVT-039')]
    #[Requirement('FR-EVT-011')]
    #[Requirement('FR-EVT-012')]
    #[Requirement('FR-EVT-024')]
    #[Requirement('FR-EVT-036')]
    #[Requirement('FR-EVT-045')]
    public function test_the_detail_view_shows_internal_data_only_to_those_who_may_edit(): void
    {
        $organizer = $this->organizer();
        $id = $this->stored($organizer);

        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Booking')
            ->where('booking.title', 'Adventskonzert')
            ->where('booking.status', 'planned')
            ->where('booking.organizer', ['id' => $this->anna, 'name' => 'Anna Muster'])
            ->where('booking.internalRemarks', 'Schlüssel beim Sakristan')
            ->where('booking.parishes', ['St. Martin'])
            ->where('booking.rooms', ['STM-SAAL'])
            ->where('booking.equipment', [])
            ->where('booking.createdBy', 'Anna Muster')
            ->where('booking.lastChangedBy', 'Anna Muster')
            ->where('booking.deletedAt', null)
            ->where('access', ['edit' => true, 'delete' => false, 'duplicate' => true, 'series' => true, 'missing' => null]));

        $this->actingAs($this->account([]));
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.internalRemarks', null)
            ->where('booking.organizer', null)
            ->where('booking.description', 'Mit Chor.')
            ->where('access', ['edit' => false, 'delete' => false, 'duplicate' => false, 'series' => false, 'missing' => 'permission.bookings.edit-all']));
        $this->get(route('bookings.edit', $id))->assertForbidden();
        $this->put(route('bookings.update', $id), $this->form(['title' => 'X']))->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.internalRemarks', 'Schlüssel beim Sakristan')
            ->where('booking.organizer.name', 'Anna Muster'));

        $this->get(route('bookings.show', 999))->assertNotFound();
    }

    #[Requirement('FR-CAL-058')]
    public function test_the_address_of_a_booking_opens_it_and_tells_whoever_may_not_read_it_only_that(): void
    {
        $id = $this->stored($this->organizer());

        // The address names the booking and nothing of the session or the tenant.
        self::assertSame("/bookings/{$id}", route('bookings.show', $id, false));
        $this->actingAs($this->account([]));
        $this->get("/bookings/{$id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('booking.id', $id));

        // A deleted booking and one that never was give the same statement, without booking data.
        DB::table('bookings')->where('id', $id)->update(['deleted_at' => '2026-12-01 10:00:00', 'deleted_by' => 999]);
        foreach ([$id, 99999] as $asked) {
            $this->get("/bookings/{$asked}")->assertNotFound()
                ->assertSee(__('bookings.unavailable.title'))
                ->assertSee(__('bookings.unavailable.text'))
                ->assertDontSee('Adventskonzert');
        }
    }

    #[Requirement('FR-LST-057')]
    public function test_a_booking_opened_from_a_result_knows_the_way_back_and_no_other_address(): void
    {
        $id = $this->stored($this->organizer());
        $back = fn (?string $from): mixed => $this->get(route('bookings.show', ['booking' => $id, 'from' => $from]))->assertOk()->viewData('page')['props']['back'];

        self::assertNull($back(null));
        foreach (['/lists/3?past=1&sort=-title&page=2', '/lists/3', '/search/advanced?c[0][a]=title&c[0][o]=is_not_empty', '/search?q=saal&kind=bookings&fk=event&page=2', '/bookings'] as $result) {
            self::assertSame($result, $back($result));
        }
        // Another site, another page of this one and what is no address at all lead nowhere.
        foreach (['https://example.org/lists/3', '//example.org/lists/3', '/lists/3/edit', '/admin/accounts', '/listsX', '/search/advancedX', '/search?q=a b', '/lists/3?'.str_repeat('a', 2000), 'javascript:alert(1)'] as $elsewhere) {
            self::assertNull($back($elsewhere));
        }
    }

    #[Requirement('FR-EVT-025')]
    #[Requirement('FR-EVT-026')]
    #[Requirement('FR-EVT-032')]
    #[Requirement('FR-EVT-003')]
    public function test_the_organizer_edits_and_cancels_an_event_and_its_address_stays(): void
    {
        $organizer = $this->organizer();
        $id = $this->stored($organizer);

        $this->get(route('bookings.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/BookingForm')
            ->where('booking.id', $id)
            ->where('booking.start', '2026-12-20T17:00')
            ->where('booking.end', '2026-12-20T19:30')
            ->where('booking.parishes', [$this->martin])
            ->where('booking.contact_internal_only', true));

        $this->put(route('bookings.update', $id), $this->form(['status' => 'cancelled', 'kind' => 'rental']))
            ->assertRedirect(route('bookings.show', $id))
            ->assertInertiaFlash('toast.message', __('bookings.saved'));
        $booking = $this->bookings()->find($id);
        self::assertSame([BookingKind::Event, EventStatus::Cancelled], [$booking?->kind, $booking?->status]);

        $this->put(route('bookings.update', $id), $this->form(['end' => '2026-12-20T16:00']))->assertSessionHasErrors(['end' => __('bookings.problem.end_not_after_start')]);
        $this->put(route('bookings.update', 999), $this->form())->assertNotFound();
        $this->get(route('bookings.show', $id))->assertOk();
    }

    #[Requirement('FR-EVT-014')]
    #[Requirement('FR-EVT-015')]
    #[Requirement('FR-EVT-016')]
    #[Requirement('FR-EVT-017')]
    #[Requirement('FR-EVT-020')]
    #[Requirement('FR-EVT-045')]
    public function test_people_tasks_and_flags_are_saved_from_the_form_and_their_notes_stay_internal(): void
    {
        $catalogs = $this->app->make(BookingCatalogs::class);
        $key = static fn (CatalogKind $kind, string $key): int => array_values(array_filter($catalogs->entries($kind), static fn (CatalogEntry $e): bool => $e->key === $key))[0]->id;
        $reader = $key(CatalogKind::Role, 'reader');
        $collection = $key(CatalogKind::Service, 'collection');
        $beat = $this->app->make(People::class)->register('Beat', 'Keller', null);
        $organizer = $this->organizer();

        $this->actingAs($organizer)->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page
            ->where('roles.0', ['id' => $reader, 'name' => __('catalogs.default.role.reader'), 'key' => 'reader'])
            ->where('limits.roleNote', Bookings::ROLE_NOTE_LENGTH)
            ->where('limits.serviceNote', Bookings::SERVICE_NOTE_LENGTH));
        $id = $this->stored($organizer, [
            'contributors' => [$beat],
            'roles' => [['role' => $reader, 'person' => $beat, 'note' => 'Erste Lesung'], ['role' => $reader, 'person' => '', 'note' => '']],
            'services' => [['service' => $collection, 'person' => $this->anna, 'note' => 'Winterhilfe']],
            'publish_website' => '1',
            'publish_local_press' => '0',
            'publish_notice_board' => '1',
        ]);

        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.contributors', ['Beat Keller'])
            ->where('booking.contributorIds', [$beat])
            ->where('booking.roles', [
                ['name' => __('catalogs.default.role.reader'), 'key' => 'reader', 'person' => 'Beat Keller', 'note' => 'Erste Lesung', 'personId' => $beat],
                ['name' => __('catalogs.default.role.reader'), 'key' => 'reader', 'person' => null, 'note' => null, 'personId' => null],
            ])
            ->where('booking.services.0.note', 'Winterhilfe')
            ->where('booking.services.0.key', 'collection')
            ->where('booking.publication', ['website', 'notice_board']));
        $this->get(route('bookings.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.contributors', [$beat])
            ->where('booking.roles', [['entry' => $reader, 'person' => $beat, 'note' => 'Erste Lesung'], ['entry' => $reader, 'person' => null, 'note' => '']])
            ->where('booking.services', [['entry' => $collection, 'person' => $this->anna, 'note' => 'Winterhilfe']])
            ->where('booking.publish_website', true)
            ->where('booking.publish_local_press', false));

        $this->actingAs($this->account([]));
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.roles.0.person', 'Beat Keller')
            ->where('booking.roles.0.note', null)
            ->where('booking.services.0.person', 'Anna Muster')
            ->where('booking.services.0.note', null));

        $this->actingAs($organizer);
        $this->put(route('bookings.update', $id), $this->form(['roles' => [['role' => $reader, 'person' => $beat], ['role' => $reader, 'person' => $beat]]]))
            ->assertSessionHasErrors(['roles' => __('bookings.problem.duplicate_assignment')]);
        $this->put(route('bookings.update', $id), $this->form(['roles' => [['person' => $beat]]]))->assertSessionHasErrors(['roles.0.role']);
    }

    #[Requirement('FR-EVT-027')]
    #[Requirement('FR-EVT-037')]
    public function test_a_booking_entered_in_error_is_deleted_after_confirmation_and_hidden_from_others(): void
    {
        $organizer = $this->organizer();
        $id = $this->stored($organizer);
        $this->delete(route('bookings.destroy', $id), ['confirm' => '1'])->assertForbidden();

        $deleter = $this->account([new Grant(Permission::DeleteBookings, [$this->martin])]);
        $this->actingAs($deleter);
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('access.delete', true));
        $this->delete(route('bookings.destroy', $id), [])->assertSessionHasErrors(['confirm' => __('bookings.delete_confirm_required')]);
        $this->delete(route('bookings.destroy', $id), ['confirm' => '1'])
            ->assertRedirect(route('bookings.index'))
            ->assertInertiaFlash('toast.message', __('bookings.deleted'));

        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('access', ['edit' => false, 'delete' => false, 'duplicate' => false, 'series' => false, 'missing' => 'permission.bookings.edit-all'])->whereNot('booking.deletedAt', null));
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('bookings.show', $id))->assertOk();
        $this->get(route('admin.audit.index', ['action' => 'bookings.booking-deleted']))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.action', 'bookings.booking-deleted')
            ->where('records.0.subject', 'Adventskonzert'));

        $this->actingAs($organizer);
        $this->get(route('bookings.show', $id))->assertNotFound();
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page->where('result.bookings', []));
        $this->delete(route('bookings.destroy', $id), ['confirm' => '1'])->assertNotFound();
    }

    #[Requirement('FR-EVT-002')]
    public function test_a_rental_and_a_blocked_period_are_created_with_their_own_fields(): void
    {
        $this->actingAs($this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::MaintainResources)]));
        $requested = $this->catalogId(RentalStatus::Requested);
        $renovation = $this->catalogId(BlockReason::Renovation);

        $this->post(route('bookings.store'), ['kind' => 'rental', 'title' => 'Geburtstag', 'start' => '2026-12-19T10:00', 'duration' => 240, 'rental_status' => $requested, 'external_party_name' => 'Familie Huber', 'external_party_contact' => 'Tel.', 'parishes' => [$this->baden]])->assertSessionHasNoErrors();
        $this->post(route('bookings.store'), ['kind' => 'blocked_period', 'title' => 'Umbau', 'start' => '2027-01-04T00:00', 'end' => '2027-01-10T00:00', 'block_reason' => $renovation, 'block_note' => 'Boden', 'rooms' => [$this->saal]])->assertSessionHasNoErrors();

        [$rental, $blocked] = $this->bookings()->all();
        self::assertSame(['Familie Huber', '2026-12-19 13:00'], [$rental->externalPartyName, $rental->endsAt->format('Y-m-d H:i')]);
        self::assertSame(['Boden', []], [$blocked->blockNote, $blocked->parishes]);

        $this->get(route('bookings.show', $rental->id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.rentalStatus', ['key' => 'requested', 'name' => __('catalogs.default.rental_status.requested')])
            ->where('booking.externalPartyContact', 'Tel.'));
        $this->get(route('bookings.edit', $blocked->id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.block_reason', $renovation)
            ->where('booking.rooms', [$this->saal]));
    }

    #[Requirement('FR-BKG-028')]
    #[Requirement('FR-BKG-025')]
    public function test_a_maintainer_of_resources_creates_one_blocked_period_per_target(): void
    {
        $foyer = $this->foyer;
        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]));

        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('kinds', ['blocked_period']));
        $this->post(route('bookings.store'), ['kind' => 'blocked_period', 'title' => 'Reinigung', 'start' => '2027-01-04T08:00', 'end' => '2027-01-04T12:00', 'block_reason' => $this->catalogId(BlockReason::Cleaning), 'rooms' => [$this->saal, $foyer]])
            ->assertRedirect(route('bookings.index'))
            ->assertInertiaFlash('toast.message', __('bookings.blocked_created', ['count' => '2']));
        self::assertSame([[$this->saal], [$foyer]], array_map(static fn ($booking): array => $booking->rooms, $this->bookings()->all()));

        $this->post(route('bookings.store'), ['kind' => 'rental', 'title' => 'Geburtstag', 'start' => '2026-12-19T10:00', 'duration' => 60, 'rental_status' => $this->catalogId(RentalStatus::Requested), 'external_party_name' => 'Familie Huber', 'parishes' => [$this->martin]])
            ->assertSessionHasErrors('parishes');
    }

    public function test_a_booking_by_an_account_that_was_deleted_names_no_one(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $id = $this->bookings()->create(new BookingDraft(BookingKind::Event, 'Konzert', '2026-12-20 17:00', '2026-12-20 18:00', organizer: $this->anna, parishes: [$this->martin]), $account->id);
        self::assertIsInt($id);
        DB::table('bookings')->where('id', $id)->update(['created_by' => 999]);

        $this->actingAs($account);
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page->where('booking.createdBy', null));
    }

    #[Requirement('FR-EVT-021')]
    #[Requirement('FR-ADM-018')]
    public function test_the_form_offers_the_active_publication_areas_and_the_booking_shows_the_chosen_ones(): void
    {
        $catalogs = $this->app->make(BookingCatalogs::class);
        $services = $catalogs->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($services);
        $family = $catalogs->addArea('Familien', AreaLayer::Website, $services);
        $letter = $catalogs->addArea('Wochenbrief', AreaLayer::Newsletter, null);
        self::assertIsInt($family);
        self::assertIsInt($letter);
        $organizer = $this->organizer();
        $this->actingAs($organizer);

        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('publicationAreas', [
            ['id' => $services, 'name' => __('catalogs.layer.website').': Gottesdienste', 'active' => true],
            ['id' => $family, 'name' => __('catalogs.layer.website').': Gottesdienste › Familien', 'active' => true],
            ['id' => $letter, 'name' => __('catalogs.layer.newsletter').': Wochenbrief', 'active' => true],
        ]));

        $id = $this->stored($organizer, ['publication_areas' => [$family, $letter]]);
        self::assertSame([$family, $letter], $this->bookings()->find($id)?->publicationAreas);
        $this->get(route('bookings.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('booking.publicationAreas', [__('catalogs.layer.website').': Gottesdienste › Familien', __('catalogs.layer.newsletter').': Wochenbrief']));

        self::assertNull($catalogs->setActive(CatalogKind::PublicationArea, $letter, false));
        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->has('publicationAreas', 2));
        $this->get(route('bookings.edit', $id))->assertInertia(fn (Assert $page) => $page
            ->has('publicationAreas', 3)
            ->where('publicationAreas.2.active', false)
            ->where('booking.publication_areas', [$family, $letter]));
        $this->post(route('bookings.store'), $this->form(['title' => 'Vesper', 'publication_areas' => [$letter]]))
            ->assertSessionHasErrors(['publication_areas' => __('bookings.problem.inactive_entry')]);
        $this->post(route('bookings.store'), $this->form(['title' => 'Vesper', 'publication_areas' => ['x']]))->assertSessionHasErrors('publication_areas.0');
    }
}
