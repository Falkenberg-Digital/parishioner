<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Bookings\BookingViewsController;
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
use App\Platform\Export\ICalendar;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The availability view, the print view, the calendar export and the links of one booking (ADR-0061). */
#[CoversClass(BookingViewsController::class)]
#[CoversClass(BookingsController::class)]
#[CoversClass(ConflictText::class)]
#[CoversClass(ICalendar::class)]
final class BookingViewsTest extends TestCase
{
    use TenantDatabases;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $kapelle;

    private int $beamer;

    private Account $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        Storage::disk('local')->deleteDirectory('documents');
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', 'anna.muster@example.ch');
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 1, 2));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $kapelle = $catalog->addRoom(new RoomDetails($building, $group, 'STM-KAP', 'Kapelle'));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($kapelle);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->kapelle, $this->beamer] = [$saal, $foyer, $kapelle, $beamer];
        $this->editor = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings)]);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('documents');
        parent::tearDown();
    }

    /** @param list<Grant> $grants */
    private function account(array $grants): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @param array<string, mixed> $changes */
    private function booking(array $changes = [], bool $confirm = false): int
    {
        $draft = [
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20 19:00',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ];
        $bookings = $this->app->make(Bookings::class);
        $id = $bookings->create(new BookingDraft(...$draft), $this->editor->id);
        if ($confirm && ! is_int($id)) {
            $id = $bookings->create(new BookingDraft(...[...$draft, 'confirmed' => array_map(static fn ($warning): string => $warning->key(), $id->warnings)]), $this->editor->id);
        }
        self::assertIsInt($id);

        return $id;
    }

    #[Requirement('FR-BKG-033')]
    #[Requirement('FR-EVT-037')]
    public function test_the_view_states_the_span_every_resource_its_buffer_rule_and_that_it_is_free(): void
    {
        $id = $this->booking(['equipment' => [$this->beamer], 'rooms' => [$this->saal, $this->foyer]]);

        $this->get("/bookings/{$id}/availability")->assertRedirect(route('login'));
        $this->actingAs($this->account([]))->get("/bookings/{$id}/availability")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Availability')
            ->where('booking', ['id' => $id, 'kind' => 'event', 'title' => 'Adventskonzert', 'start' => strtotime('2026-12-20 16:00 UTC'), 'end' => strtotime('2026-12-20 18:00 UTC'), 'deleted' => false])
            ->where('resources', [
                ['kind' => 'room', 'id' => $this->saal, 'code' => 'STM-SAAL', 'name' => 'Saal', 'building' => 'Pfarreizentrum', 'site' => 'Kirchplatz 1', 'bufferBefore' => 1, 'bufferAfter' => 2, 'available' => true, 'obstacles' => []],
                ['kind' => 'room', 'id' => $this->foyer, 'code' => 'STM-FOY', 'name' => 'Foyer', 'building' => 'Pfarreizentrum', 'site' => 'Kirchplatz 1', 'bufferBefore' => 0, 'bufferAfter' => 0, 'available' => true, 'obstacles' => []],
                ['kind' => 'equipment', 'id' => $this->beamer, 'name' => 'Beamer', 'available' => true, 'obstacles' => []],
            ])
            ->where('mayMaintain', false));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]))->get("/bookings/{$id}/availability")
            ->assertInertia(fn (Assert $page) => $page->where('mayMaintain', true));
        $this->get('/bookings/999/availability')->assertNotFound();
    }

    #[Requirement('FR-BKG-033')]
    #[Requirement('FR-BKG-036')]
    #[Requirement('FR-ADM-014')]
    #[Requirement('FR-ADM-015')]
    public function test_the_view_names_the_booking_or_coupling_that_prevents_a_resource_and_a_tight_turnaround(): void
    {
        $concert = $this->booking(['title' => 'Konzert', 'rooms' => [$this->kapelle], 'equipment' => [$this->beamer]]);
        $basar = $this->booking(['title' => 'Basar', 'start' => '2026-12-21 10:00', 'end' => '2026-12-21 12:00'], true);
        $planned = $this->booking(['title' => 'Probe', 'status' => EventStatus::Planned, 'rooms' => [$this->saal, $this->foyer], 'equipment' => [$this->beamer]], true);

        $this->actingAs($this->editor)->get("/bookings/{$planned}/availability")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('resources.0.available', true)
            ->where('resources.0.obstacles.0.type', 'tight')
            ->where('resources.0.obstacles.0.booking', $basar)
            ->where('resources.0.obstacles.0.title', 'Basar')
            ->where('resources.0.obstacles.0.text', fn (string $text): bool => str_starts_with($text, 'Tight turnaround: “Saal” keeps 1 days free before and 2 days after each booking, and “Basar” (12/21/26'))
            ->has('resources.0.obstacles', 1)
            ->where('resources.1.obstacles', [])
            ->where('resources.2.available', true)
            ->where('resources.2.obstacles.0.type', 'soft')
            ->where('resources.2.obstacles.0.booking', $concert));

        $held = $this->booking(['title' => 'Empfang', 'start' => '2026-12-27 17:00', 'end' => '2026-12-27 19:00', 'rooms' => [$this->foyer]]);
        $chapel = $this->booking(['title' => 'Andacht', 'start' => '2026-12-27 18:00', 'end' => '2026-12-27 18:30', 'rooms' => [$this->kapelle]]);
        self::assertIsInt($this->app->make(ResourceCatalog::class)->couple($this->foyer, $this->kapelle, 'Gemeinsamer Eingang'));

        $this->get("/bookings/{$chapel}/availability")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('resources.0.id', $this->kapelle)
            ->where('resources.0.available', false)
            ->where('resources.0.obstacles.0.type', 'coupled')
            ->where('resources.0.obstacles.0.booking', $held)
            ->where('resources.0.obstacles.0.title', 'Empfang')
            ->where('resources.0.obstacles.0.text', fn (string $text): bool => str_contains($text, 'Kapelle') && str_contains($text, 'Foyer') && str_contains($text, 'Empfang') && str_contains($text, 'Gemeinsamer Eingang')));
    }

    #[Requirement('FR-BKG-033')]
    public function test_a_cancelled_or_deleted_booking_meets_nothing_and_a_deleted_one_is_hidden_from_others(): void
    {
        $this->booking(['title' => 'Empfang']);
        $cancelled = $this->booking(['title' => 'Probe', 'status' => EventStatus::Cancelled]);
        $deleted = $this->booking(['title' => 'Irrtum', 'status' => EventStatus::Planned], true);
        $this->app->make(Bookings::class)->delete($deleted, $this->editor->id);

        $this->actingAs($this->editor)->get("/bookings/{$cancelled}/availability")->assertInertia(fn (Assert $page) => $page->where('resources.0.obstacles', []));
        $this->get("/bookings/{$deleted}/availability")->assertOk()->assertInertia(fn (Assert $page) => $page->where('booking.deleted', true)->where('resources.0.obstacles', []));
        $this->get("/bookings/{$deleted}/calendar.ics")->assertNotFound();

        $this->actingAs($this->account([]));
        $this->get("/bookings/{$deleted}/availability")->assertNotFound();
        $this->get("/bookings/{$deleted}/print")->assertNotFound();
        $this->get("/bookings/{$deleted}/calendar.ics")->assertNotFound();
    }

    #[Requirement('FR-EVT-040')]
    #[Requirement('FR-EVT-041')]
    public function test_the_detail_view_links_each_resource_and_offers_the_message_only_with_the_contact_data(): void
    {
        $id = $this->booking(['equipment' => [$this->beamer]]);

        $this->actingAs($this->account([]))->get("/bookings/{$id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('links', [
                'resources' => [
                    ['kind' => 'room', 'id' => $this->saal, 'label' => 'STM-SAAL'],
                    ['kind' => 'equipment', 'id' => $this->beamer, 'label' => 'Beamer'],
                ],
                'maintain' => false,
                'organizerEmail' => null,
            ]));
        $this->actingAs($this->account([new Grant(Permission::ViewContactData), new Grant(Permission::MaintainResources)]))->get("/bookings/{$id}")
            ->assertInertia(fn (Assert $page) => $page->where('links.organizerEmail', 'anna.muster@example.ch')->where('links.maintain', true));

        $internal = $this->booking(['title' => 'Intern', 'rooms' => [], 'contactInternalOnly' => true]);
        $this->actingAs($this->account([new Grant(Permission::ViewContactData)]))->get("/bookings/{$internal}")
            ->assertInertia(fn (Assert $page) => $page->where('booking.organizer', null)->where('links.organizerEmail', null)->where('links.resources', []));
    }

    #[Requirement('FR-EVT-041')]
    #[Requirement('INT-EXP-017')]
    public function test_the_print_view_shows_what_is_public_without_internal_remarks_and_internal_documents(): void
    {
        $id = $this->booking(['shortTitle' => 'Konzert', 'topic' => 'Musik', 'description' => 'Mit dem Kirchenchor.', 'internalRemarks' => 'Schlüssel beim Sigristen.', 'equipment' => [$this->beamer]]);
        $upload = static fn (string $name): UploadedFile => new UploadedFile(SampleFiles::pdf(), $name, null, null, true);
        $this->actingAs($this->editor);
        $this->post(route('bookings.documents.store', $id), ['file' => $upload('programm.pdf'), 'audience' => 'external', 'label' => 'Programm'])->assertSessionHasNoErrors();
        $this->post(route('bookings.documents.store', $id), ['file' => $upload('ablauf.pdf'), 'audience' => 'internal', 'label' => 'Ablauf intern'])->assertSessionHasNoErrors();

        $response = $this->get("/bookings/{$id}/print")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('print/Booking')
            ->where('booking.id', $id)
            ->where('booking.kind', 'event')
            ->where('booking.title', 'Adventskonzert')
            ->where('booking.start', strtotime('2026-12-20 16:00 UTC'))
            ->where('booking.end', strtotime('2026-12-20 18:00 UTC'))
            ->where('booking.shortTitle', 'Konzert')
            ->where('booking.topic', 'Musik')
            ->where('booking.description', 'Mit dem Kirchenchor.')
            ->where('booking.status', 'confirmed')
            ->where('booking.organizer', 'Anna Muster')
            ->where('booking.externalPartyName', null)
            ->where('booking.parishes', ['St. Martin'])
            ->where('booking.rooms', ['Saal'])
            ->where('booking.equipment', ['Beamer'])
            ->where('booking.contributors', [])
            ->where('booking.roles', [])
            ->where('booking.publication', [])
            ->missing('booking.internalRemarks')
            ->missing('booking.externalPartyContact')
            ->where('documents', ['Programm'])
            ->where('paper', 'a4')
            ->where('papers', BookingsController::PAPERS));
        $this->get("/bookings/{$id}/print?paper=a5")->assertInertia(fn (Assert $page) => $page->where('paper', 'a5'));
        $this->get("/bookings/{$id}/print?paper=b5")->assertInertia(fn (Assert $page) => $page->where('paper', 'a4'));
        self::assertStringNotContainsString('Sigristen', (string) $response->getContent());
        self::assertStringNotContainsString('Ablauf intern', (string) $response->getContent());
        $this->get('/bookings/999/print')->assertNotFound();
        $this->post(route('logout'));
        $this->get("/bookings/{$id}/print")->assertRedirect(route('login'));
    }

    #[Requirement('FR-EVT-041')]
    #[Requirement('INT-CAL-001')]
    #[Requirement('INT-CAL-004')]
    public function test_the_calendar_export_is_one_entry_with_start_end_title_and_location(): void
    {
        $id = $this->booking(['description' => "Mit dem Kirchenchor.\nEintritt frei", 'internalRemarks' => 'Schlüssel beim Sigristen.', 'rooms' => [$this->saal, $this->foyer]]);

        $this->get("/bookings/{$id}/calendar.ics")->assertRedirect(route('login'));
        $response = $this->actingAs($this->account([]))->get("/bookings/{$id}/calendar.ics")->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Content-Disposition', "attachment; filename=\"booking-{$id}.ics\"");

        self::assertSame(implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Parishioner//Booking//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            "UID:booking-{$id}@tenant-a.localhost",
            'DTSTAMP:20261206T090000Z',
            'DTSTART:20261220T160000Z',
            'DTEND:20261220T180000Z',
            'SUMMARY:Adventskonzert',
            'LOCATION:Saal\, Pfarreizentrum\, Kirchplatz 1\; Foyer\, Pfarreizentrum\, Ki',
            ' rchplatz 1',
            'DESCRIPTION:Mit dem Kirchenchor.\nEintritt frei',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]), $response->getContent());

        $bare = $this->booking(['title' => 'Sitzung', 'rooms' => [], 'start' => '2026-12-22 10:00', 'end' => '2026-12-22 11:00']);
        $content = (string) $this->get("/bookings/{$bare}/calendar.ics")->assertOk()->getContent();
        self::assertStringNotContainsString('LOCATION', $content);
        self::assertStringNotContainsString('DESCRIPTION', $content);
        $this->get('/bookings/999/calendar.ics')->assertNotFound();
    }
}
