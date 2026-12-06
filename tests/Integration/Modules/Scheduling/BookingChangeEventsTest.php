<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingChange;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingChangeListener;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\Series;
use App\Modules\Scheduling\Infrastructure\ChangeEvents;
use App\Modules\Scheduling\Infrastructure\DeliverBookingChange;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Booking change events in the outbox, the contract package C relies on (ADR-0059). */
#[CoversClass(ChangeEvents::class)]
#[CoversClass(DeliverBookingChange::class)]
final class BookingChangeEventsTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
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
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        [$this->saal, $this->foyer] = [$saal, $foyer];
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [
            new Grant(Permission::CreateBookings),
            new Grant(Permission::EditAllBookings),
            new Grant(Permission::DeleteBookings),
            new Grant(Permission::MaintainResources),
            new Grant(Permission::ApproveRooms),
        ]);
        RecordChanges::$changes = [];
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        parent::tearDown();
    }

    /** @param array<string, mixed> $changes */
    private function draft(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Chorprobe',
            'start' => '2027-03-21 10:00',
            'end' => '2027-03-21 11:30',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->foyer],
            ...$changes,
        ]);
    }

    private function event(): int
    {
        $id = $this->bookings->create($this->draft(), $this->account);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * The events in the outbox, oldest first.
     *
     * @return list<array{string, array<string, mixed>}>
     */
    private static function events(): array
    {
        $events = [];
        foreach (DB::table(OutboxTable::TABLE)->orderBy('id')->get()->all() as $row) {
            self::assertSame(DeliverBookingChange::class, $row->handler);
            self::assertIsString($row->message_key);
            self::assertIsString($row->payload);
            $payload = json_decode($row->payload, true);
            self::assertIsArray($payload);
            /** @var array<string, mixed> $payload */
            $events[] = [$row->message_key, $payload];
        }

        return $events;
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn (array $event): string => $event[0], self::events());
    }

    /** @return array<string, mixed> */
    private static function last(): array
    {
        $events = self::events();

        return $events === [] ? self::fail('No event.') : $events[count($events) - 1][1];
    }

    #[Requirement('FR-NTF-001')]
    #[Requirement('FR-NTF-005')]
    #[Requirement('NFR-OPS-007')]
    public function test_creating_a_booking_writes_one_created_event_with_revision_one(): void
    {
        $id = $this->event();

        self::assertSame(["booking.changed:{$id}:1"], self::keys());
        self::assertSame([
            'booking' => $id,
            'revision' => 1,
            'kind' => 'event',
            'change' => 'created',
            'changes' => [],
            'account' => $this->account,
            'at' => '2026-12-06T09:00:00Z',
        ], self::last());
        self::assertSame(1, DB::table('bookings')->where('id', $id)->value('revision'));
    }

    #[Requirement('FR-NTF-001')]
    #[Requirement('FR-NTF-003')]
    public function test_a_save_writes_one_event_naming_each_changed_attribute_before_and_after(): void
    {
        $id = $this->event();

        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe', 'end' => '2027-03-21 12:00', 'rooms' => [$this->saal]]), $this->account));

        self::assertSame(["booking.changed:{$id}:1", "booking.changed:{$id}:2"], self::keys());
        $event = self::last();
        self::assertSame(['changed', 2], [$event['change'], $event['revision']]);
        self::assertSame([
            'title' => ['Chorprobe', 'Probe'],
            'end' => ['2027-03-21T10:30:00Z', '2027-03-21T11:00:00Z'],
            'rooms' => [[$this->foyer], [$this->saal]],
            'roomApproval' => ['not_required', 'not_approved'],
        ], $event['changes']);
    }

    #[Requirement('FR-NTF-001')]
    public function test_a_save_that_changes_nothing_or_is_refused_writes_no_event(): void
    {
        $id = $this->event();
        $other = $this->bookings->create($this->draft(['title' => 'Sitzung', 'start' => '2027-03-22 10:00', 'end' => '2027-03-22 11:00']), $this->account);
        self::assertIsInt($other);

        self::assertNull($this->bookings->update($id, $this->draft(), $this->account));
        self::assertInstanceOf(BookingProblems::class, $this->bookings->update($other, $this->draft(['title' => 'Sitzung']), $this->account));

        self::assertSame(["booking.changed:{$id}:1", "booking.changed:{$other}:1"], self::keys());
        self::assertSame(1, DB::table('bookings')->where('id', $other)->value('revision'));
    }

    #[Requirement('FR-NTF-005')]
    public function test_cancelling_and_deleting_write_their_own_change(): void
    {
        $id = $this->event();

        self::assertNull($this->bookings->update($id, $this->draft(['status' => EventStatus::Cancelled]), $this->account));
        self::assertSame(['cancelled', ['status' => ['confirmed', 'cancelled']]], [self::last()['change'], self::last()['changes']]);

        self::assertTrue($this->bookings->delete($id, $this->account));
        self::assertSame(['deleted', 3, []], [self::last()['change'], self::last()['revision'], self::last()['changes']]);
    }

    #[Requirement('FR-EVT-021')]
    #[Requirement('FR-NTF-005')]
    public function test_a_change_of_the_publication_areas_is_an_attribute_of_the_event(): void
    {
        $area = $this->app->make(BookingCatalogs::class)->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($area);
        $id = $this->event();

        self::assertNull($this->bookings->update($id, $this->draft(['publicationAreas' => [$area]]), $this->account));

        self::assertSame(['publicationAreas' => [[], [$area]]], self::last()['changes']);
    }

    #[Requirement('FR-NTF-005')]
    public function test_links_organizer_and_flags_carry_ids_and_booleans(): void
    {
        $bert = $this->app->make(People::class)->register('Bert', 'Beispiel', null);
        $id = $this->event();

        self::assertNull($this->bookings->update($id, $this->draft(['organizer' => $bert, 'contributors' => [$this->anna], 'publishWebsite' => true]), $this->account));

        self::assertSame([
            'organizer' => [$this->anna, $bert],
            'publishWebsite' => [false, true],
            'contributors' => [[], [$this->anna]],
        ], self::last()['changes']);
    }

    #[Requirement('FR-NTF-005')]
    public function test_an_approval_decision_writes_an_approval_event(): void
    {
        $id = $this->bookings->create($this->draft(['rooms' => [$this->saal]]), $this->account);
        self::assertIsInt($id);

        self::assertNull($this->app->make(Approvals::class)->decide($id, ApprovalGroup::Rooms, true, null, $this->account));

        self::assertSame(['approval', 2, ['roomApproval' => ['not_approved', 'approved']]], [self::last()['change'], self::last()['revision'], self::last()['changes']]);
    }

    #[Requirement('FR-NTF-005')]
    public function test_document_changes_write_documents_events(): void
    {
        $id = $this->event();
        $documents = $this->app->make(BookingDocuments::class);

        $document = $documents->add($id, SampleFiles::pdf(), 'Programm.pdf', DocumentAudience::Internal, 'Programm', $this->account);
        self::assertIsInt($document);
        self::assertSame(['documents', ['document' => [null, ['id' => $document, 'file' => 'Programm.pdf', 'label' => 'Programm', 'audience' => 'internal']]]], [self::last()['change'], self::last()['changes']]);

        self::assertNull($documents->remove($id, $document, $this->account));
        self::assertSame([['id' => $document, 'file' => 'Programm.pdf', 'label' => 'Programm', 'audience' => 'internal'], null], self::last()['changes']['document'] ?? null);
        self::assertSame(3, self::last()['revision']);
    }

    #[Requirement('FR-NTF-001')]
    public function test_a_series_writes_one_event_per_occurrence_and_marks_the_source(): void
    {
        $source = $this->event();

        $series = $this->app->make(Series::class)->create($source, 7, '2027-04-04', ['2027-03-21', '2027-03-28', '2027-04-04'], $this->account);
        self::assertIsInt($series);

        $events = array_map(static fn (array $event): array => [$event[1]['change'], $event[1]['revision']], self::events());
        self::assertSame([['created', 1], ['changed', 2], ['created', 1], ['created', 1]], $events);
        self::assertSame(['series' => [null, $series]], self::events()[1][1]['changes']);

        self::assertTrue($this->app->make(Series::class)->detach($source, $this->account));
        self::assertSame(['series' => [$series, null]], self::last()['changes']);
    }

    #[Requirement('FR-NTF-001')]
    public function test_a_blocked_period_for_several_targets_writes_one_event_per_target(): void
    {
        $ids = DB::table('bookings')->pluck('id')->all();
        $created = $this->bookings->create(new BookingDraft(BookingKind::BlockedPeriod, 'Reinigung', '2027-03-21 08:00', '2027-03-21 12:00', blockReason: $this->catalogId(BlockReason::Cleaning), rooms: [$this->saal, $this->foyer]), $this->account);
        self::assertIsInt($created);

        $new = DB::table('bookings')->whereNotIn('id', $ids)->orderBy('id')->pluck('id')->all();
        self::assertCount(2, $new);
        self::assertSame(array_map(static fn (mixed $id): string => 'booking.changed:'.(is_numeric($id) ? (int) $id : 0).':1', $new), self::keys());
        self::assertSame('blocked_period', self::last()['kind']);
    }

    #[Requirement('NFR-OPS-004')]
    #[Requirement('NFR-OPS-007')]
    public function test_the_drain_hands_each_event_once_to_every_registered_listener(): void
    {
        $this->app->tag([RecordChanges::class], BookingChangeListener::TAG);
        $id = $this->event();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe']), $this->account));

        $this->app->make(Drain::class)->run();
        DB::table(OutboxTable::TABLE)->update(['relayed_at' => null]);
        $this->app->make(Drain::class)->run();

        self::assertEquals([
            new BookingChange($id, 1, BookingKind::Event, BookingChangeKind::Created, [], $this->account, new DateTimeImmutable('2026-12-06 09:00:00 UTC')),
            new BookingChange($id, 2, BookingKind::Event, BookingChangeKind::Changed, ['title' => ['Chorprobe', 'Probe']], $this->account, new DateTimeImmutable('2026-12-06 09:00:00 UTC')),
        ], RecordChanges::$changes);
    }

    public function test_without_a_listener_the_event_is_consumed(): void
    {
        $this->event();

        $this->app->make(Drain::class)->run();

        self::assertSame(0, DB::table(OutboxTable::TABLE)->whereNull('relayed_at')->count());
        self::assertSame(1, DB::table('processed_messages')->count());
        self::assertSame([], RecordChanges::$changes);
    }
}

/** A listener that keeps what it was given. */
final class RecordChanges implements BookingChangeListener
{
    /** @var list<BookingChange> */
    public static array $changes = [];

    public function changed(BookingChange $change): void
    {
        self::$changes[] = $change;
    }
}
