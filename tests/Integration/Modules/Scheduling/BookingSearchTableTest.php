<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\FactShape;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Infrastructure\BookingSearchTable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The booking query against the database (ADR-0077 items 7, 9 and 11): every fact with every test
 * that fits it, the condition tree, the order and the pages. The rows are written directly, because
 * only the statement is under test; the tenant's zone is Europe/Zurich.
 */
#[CoversClass(BookingSearchTable::class)]
#[CoversClass(BookingCondition::class)]
#[CoversClass(BookingFact::class)]
#[CoversClass(FactTest::class)]
#[CoversClass(BookingOrder::class)]
#[CoversClass(BookingQuery::class)]
#[CoversClass(BookingTally::class)]
final class BookingSearchTableTest extends TestCase
{
    use TenantDatabases;

    private BookingSearch $search;

    private int $parish;

    private int $saal;

    private int $keller;

    private int $building;

    private int $group;

    private int $beamer;

    private int $role;

    private int $otherRole;

    private int $service;

    private int $area;

    /** A confirmed concert on Sunday 20 December 2026, 18:00 to 20:00 local time, the first of a series. */
    private int $concert;

    /** Its second occurrence a week later, planned, bare of everything optional. */
    private int $repeat;

    /** A rental that starts on Sunday 28 March 2027 at 00:30 local time, which is still Saturday in UTC. */
    private int $rental;

    /** A blocked period in summer time: Monday 5 July 2027, 00:30 local, which is Sunday 22:30 UTC. */
    private int $block;

    protected function setUp(): void
    {
        parent::setUp();
        $this->search = $this->app->make(BookingSearch::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        $resources = $this->app->make(ResourceCatalog::class);
        self::assertIsInt($parish);
        $building = $resources->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $resources->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $resources->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $cellars = $resources->addGroup('Keller');
        self::assertIsInt($cellars);
        $keller = $resources->addRoom(new RoomDetails($building, $cellars, 'STM-KEL', 'Keller'));
        $beamer = $resources->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($keller);
        self::assertIsInt($beamer);
        [$this->parish, $this->building, $this->group, $this->saal, $this->keller, $this->beamer] = [$parish, $building, $group, $saal, $keller, $beamer];
        $catalogs = $this->app->make(BookingCatalogs::class);
        [$this->role, $this->otherRole] = [$catalogs->entries(CatalogKind::Role)[0]->id, $catalogs->entries(CatalogKind::Role)[1]->id];
        $this->service = $catalogs->entries(CatalogKind::Service)[0]->id;
        $area = $catalogs->addArea('Quartier', AreaLayer::cases()[0], null);
        self::assertIsInt($area);
        $this->area = $area;
        $rentalStatus = $catalogs->entries(CatalogKind::RentalStatus)[0]->id;
        $blockReason = $catalogs->entries(CatalogKind::BlockReason)[0]->id;

        $this->concert = $this->booking(['title' => 'Adventskonzert im Saal', 'short_title' => 'Konzert', 'topic' => 'Advent', 'description' => 'Chor und Orgel, Eintritt frei (50%)', 'internal_remarks' => 'Schlüssel beim Sakristan', 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 19:00:00', 'status' => 'confirmed', 'organizer_person_id' => 11, 'contact_internal_only' => true, 'publish_notice_board' => true, 'room_approval' => 'approved', 'created_by' => 5, 'created_at' => '2026-12-01 08:00:00', 'last_changed_by' => 6, 'last_changed_at' => '2026-12-02 08:00:00']);
        $this->repeat = $this->booking(['title' => 'Adventskonzert', 'starts_at' => '2026-12-27 17:00:00', 'ends_at' => '2026-12-27 18:30:00', 'status' => 'planned', 'created_at' => '2026-12-01 08:00:00', 'last_changed_at' => '2026-12-01 08:00:00']);
        $this->rental = $this->booking(['kind' => 'rental', 'title' => 'Geburtstag', 'starts_at' => '2027-03-27 23:30:00', 'ends_at' => '2027-03-28 03:00:00', 'rental_status_id' => $rentalStatus, 'renter_person_id' => 12, 'publish_local_press' => true]);
        $this->block = $this->booking(['kind' => 'blocked_period', 'title' => 'Revision der Orgel', 'starts_at' => '2027-07-04 22:30:00', 'ends_at' => '2027-07-05 06:00:00', 'block_reason_id' => $blockReason]);
        $this->booking(['title' => 'Gelöscht', 'deleted_at' => '2026-12-03 08:00:00', 'deleted_by' => 5]);

        $series = (int) DB::table('booking_series')->insertGetId(['origin_booking_id' => $this->concert, 'interval_days' => 7, 'last_date' => '2026-12-27', 'created_by' => 5, 'created_at' => '2026-12-01 08:00:00', 'generated_at' => '2026-12-01 08:00:00']);
        DB::table('bookings')->whereIn('id', [$this->concert, $this->repeat])->update(['series_id' => $series]);
        DB::table('booking_parishes')->insert(['booking_id' => $this->concert, 'parish_id' => $parish]);
        DB::table('booking_rooms')->insert([['booking_id' => $this->concert, 'room_id' => $saal], ['booking_id' => $this->rental, 'room_id' => $keller]]);
        DB::table('booking_equipment')->insert(['booking_id' => $this->concert, 'equipment_id' => $beamer]);
        DB::table('booking_contributors')->insert(['booking_id' => $this->concert, 'person_id' => 13]);
        DB::table('booking_roles')->insert([
            ['booking_id' => $this->concert, 'position' => 1, 'role_id' => $this->role, 'person_id' => 14],
            ['booking_id' => $this->repeat, 'position' => 1, 'role_id' => $this->otherRole, 'person_id' => null],
        ]);
        DB::table('booking_services')->insert([
            ['booking_id' => $this->concert, 'position' => 1, 'service_id' => $this->service, 'person_id' => 15],
            ['booking_id' => $this->repeat, 'position' => 1, 'service_id' => $this->service, 'person_id' => null],
        ]);
        DB::table('booking_publication_areas')->insert(['booking_id' => $this->concert, 'publication_area_id' => $this->area]);
        DB::table('booking_documents')->insert(['booking_id' => $this->concert, 'audience' => 'internal', 'file_name' => 'programm.pdf', 'stored_name' => 'a', 'type' => 'pdf', 'bytes' => 1, 'checksum' => str_repeat('0', 64), 'checked_by' => 'test', 'checked_at' => '2026-12-01 08:00:00', 'uploaded_by' => 5, 'uploaded_at' => '2026-12-01 08:00:00']);
        $conflict = ['booking_id' => $this->concert, 'other_booking_id' => $this->rental, 'resource_id' => $saal, 'other_resource_id' => $saal, 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 19:00:00', 'detected_at' => '2026-12-01 08:00:00', 'detected_by' => 5];
        DB::table('booking_conflicts')->insert([
            ['open_key' => 'a', 'type' => 'soft', 'resource_kind' => 'room', 'resolved_at' => null] + $conflict,
            ['open_key' => null, 'type' => 'tight', 'resource_kind' => 'room', 'resolved_at' => '2026-12-02 08:00:00'] + $conflict,
            ['open_key' => 'b', 'type' => 'tight', 'resource_kind' => 'equipment', 'resolved_at' => null, 'booking_id' => $this->repeat, 'other_booking_id' => $this->concert] + $conflict,
        ]);
    }

    /** @param array<string, mixed> $values */
    private function booking(array $values): int
    {
        return (int) DB::table('bookings')->insertGetId($values + [
            'kind' => 'event',
            'starts_at' => '2026-12-10 09:00:00',
            'ends_at' => '2026-12-10 10:00:00',
            'created_by' => 7,
            'created_at' => '2026-11-01 08:00:00',
            'last_changed_by' => 7,
            'last_changed_at' => '2026-11-01 08:00:00',
        ]);
    }

    /**
     * The bookings of every kind that meet the test, in the order of their start.
     *
     * @param  list<int|string|bool>  $values
     * @return list<int>
     */
    private function found(BookingFact $fact, FactTest $test, array $values = [], ?int $qualifier = null): array
    {
        return $this->meeting(BookingCondition::test($fact, $test, $values, $qualifier));
    }

    /** @return list<int> */
    private function meeting(BookingCondition $condition): array
    {
        $query = new BookingQuery(BookingKind::cases(), $condition);
        $page = $this->search->page($query, 0, 50);
        self::assertSame(count($page), $this->search->count($query));

        return $page;
    }

    #[Requirement('FR-LST-002')]
    #[Requirement('FR-LST-003')]
    public function test_every_booking_that_is_not_deleted_is_found_by_its_kind_in_the_order_of_its_start(): void
    {
        $all = [$this->concert, $this->repeat, $this->rental, $this->block];

        self::assertSame($all, $this->meeting(BookingCondition::all()));
        self::assertSame([], $this->meeting(BookingCondition::any()));
        self::assertSame($all, $this->meeting(BookingCondition::not(BookingCondition::any())));
        self::assertSame([$this->rental], $this->search->page(new BookingQuery([BookingKind::Rental], BookingCondition::all()), 0, 50));
        self::assertSame(1, $this->search->count(new BookingQuery([BookingKind::BlockedPeriod], BookingCondition::all())));
        self::assertSame([], $this->search->page(new BookingQuery([], BookingCondition::all()), 0, 50));
        self::assertSame(0, $this->search->count(new BookingQuery([], BookingCondition::all())));
    }

    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-021')]
    public function test_texts_are_tested_without_regard_to_case_and_a_missing_text_meets_only_empty(): void
    {
        self::assertSame([$this->repeat], $this->found(BookingFact::Title, FactTest::Is, ['adventskonzert']));
        self::assertSame([$this->repeat, $this->rental], $this->found(BookingFact::Title, FactTest::Is, ['ADVENTSKONZERT', 'Geburtstag']));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Title, FactTest::Contains, ['KONZERT']));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Title, FactTest::StartsWith, ['advents']));
        self::assertSame([], $this->found(BookingFact::Title, FactTest::StartsWith, ['konzert']));
        self::assertSame([$this->concert], $this->found(BookingFact::Topic, FactTest::Contains, ['adv']));
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->found(BookingFact::ShortTitle, FactTest::IsEmpty));
        self::assertSame([], $this->found(BookingFact::Title, FactTest::IsEmpty));
        // "Not" covers the bookings without the text as well.
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->meeting(BookingCondition::not(BookingCondition::test(BookingFact::Topic, FactTest::Contains, ['adv']))));
        // The signs of a pattern are plain characters.
        self::assertSame([$this->concert], $this->found(BookingFact::Description, FactTest::Contains, ['(50%)']));
        self::assertSame([], $this->found(BookingFact::Description, FactTest::Contains, ['5_%']));
        self::assertSame([], $this->found(BookingFact::Title, FactTest::Contains, ['%']));
        self::assertSame([$this->concert], $this->found(BookingFact::InternalRemarks, FactTest::Contains, ['sakristan']));
    }

    #[Requirement('FR-SRC-005')]
    public function test_a_word_prefix_matches_the_beginning_of_a_word_only(): void
    {
        self::assertSame([$this->concert], $this->found(BookingFact::Title, FactTest::WordPrefix, ['saa']));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Title, FactTest::WordPrefix, ['ADVENT']));
        self::assertSame([], $this->found(BookingFact::Title, FactTest::WordPrefix, ['konzert']));
        self::assertSame([$this->block], $this->found(BookingFact::Title, FactTest::WordPrefix, ['orgel']));
        self::assertSame([$this->concert], $this->found(BookingFact::Description, FactTest::WordPrefix, ['orgel']));
        self::assertSame([$this->concert], $this->found(BookingFact::InternalRemarks, FactTest::WordPrefix, ['schlüssel']));
        self::assertSame([], $this->found(BookingFact::InternalRemarks, FactTest::WordPrefix, ['üssel']));
        // A sign of a pattern is a plain character here too.
        self::assertSame([], $this->found(BookingFact::Title, FactTest::WordPrefix, ['.dvent']));
        self::assertSame([$this->concert], $this->found(BookingFact::Description, FactTest::WordPrefix, ['50%']));
    }

    #[Requirement('FR-SRC-003')]
    public function test_single_values_of_a_booking(): void
    {
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Kind, FactTest::Is, ['rental', 'blocked_period']));
        self::assertSame([$this->concert], $this->found(BookingFact::Status, FactTest::Is, ['confirmed']));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Status, FactTest::IsEmpty));
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->meeting(BookingCondition::not(BookingCondition::test(BookingFact::Status, FactTest::Is, ['confirmed']))));
        self::assertSame([$this->concert], $this->found(BookingFact::RoomApproval, FactTest::Is, ['approved']));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $this->found(BookingFact::EquipmentApproval, FactTest::Is, ['not_required']));
        self::assertSame([$this->rental], $this->found(BookingFact::RentalStatus, FactTest::Is, [(int) DB::table('bookings')->where('id', $this->rental)->value('rental_status_id')]));
        self::assertSame([$this->block], $this->found(BookingFact::BlockReason, FactTest::Is, [(int) DB::table('bookings')->where('id', $this->block)->value('block_reason_id')]));
        self::assertSame([$this->concert], $this->found(BookingFact::Organizer, FactTest::Is, [10, 11]));
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->found(BookingFact::Organizer, FactTest::IsEmpty));
        self::assertSame([$this->rental], $this->found(BookingFact::Renter, FactTest::Is, [12]));
        self::assertSame([$this->concert], $this->found(BookingFact::CreatedBy, FactTest::Is, [5]));
        self::assertSame([$this->concert], $this->found(BookingFact::LastChangedBy, FactTest::Is, [6]));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Series, FactTest::Is, [(int) DB::table('booking_series')->value('id')]));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Series, FactTest::IsEmpty));
    }

    #[Requirement('FR-SRC-023')]
    public function test_the_position_in_a_series(): void
    {
        self::assertSame([$this->concert], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['first']));
        self::assertSame([$this->repeat], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['member']));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['none']));
        self::assertSame([$this->concert, $this->rental, $this->block], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['none', 'first']));
        self::assertSame([], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['last']));
        self::assertSame([], $this->found(BookingFact::SeriesPosition, FactTest::IsEmpty));

        // When the first occurrence is deleted, the next one is the first.
        DB::table('bookings')->where('id', $this->concert)->update(['deleted_at' => '2026-12-03 08:00:00']);
        self::assertSame([$this->repeat], $this->found(BookingFact::SeriesPosition, FactTest::Is, ['first']));
    }

    #[Requirement('FR-SRC-023')]
    #[Requirement('FR-LST-011')]
    public function test_the_weekday_is_the_local_one_in_winter_and_in_summer_time(): void
    {
        // Both concerts are on a Sunday; the rental starts on Sunday 00:30 local, Saturday in UTC, on
        // the day summer time begins; the blocked period on Monday 00:30 local, Sunday in UTC.
        self::assertSame([$this->concert, $this->repeat, $this->rental], $this->found(BookingFact::Weekday, FactTest::Is, [7]));
        self::assertSame([$this->block], $this->found(BookingFact::Weekday, FactTest::Is, [1]));
        self::assertSame([], $this->found(BookingFact::Weekday, FactTest::Is, [6]));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $this->found(BookingFact::Weekday, FactTest::Is, [1, 7]));
        self::assertSame([], $this->found(BookingFact::Weekday, FactTest::IsEmpty));

        // With bookings on one side of every transition only, one offset serves.
        DB::table('bookings')->whereIn('id', [$this->rental, $this->block])->update(['starts_at' => '2026-12-21 23:30:00']);
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Weekday, FactTest::Is, [7]));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Weekday, FactTest::Is, [2]));

        // Without any booking there is no span to read.
        DB::table('bookings')->update(['series_id' => null]);
        foreach (['booking_conflicts', 'booking_series', 'booking_parishes', 'booking_rooms', 'booking_equipment', 'booking_contributors', 'booking_roles', 'booking_services', 'booking_publication_areas', 'booking_documents', 'bookings'] as $table) {
            DB::table($table)->delete();
        }
        self::assertSame([], $this->found(BookingFact::Weekday, FactTest::Is, [7]));
    }

    #[Requirement('FR-LST-011')]
    #[Requirement('FR-SRC-003')]
    public function test_instants_durations_and_flags(): void
    {
        self::assertSame([$this->concert], $this->found(BookingFact::Start, FactTest::Before, ['2026-12-27 17:00:00']));
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->found(BookingFact::Start, FactTest::From, ['2026-12-27 17:00:00']));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Start, FactTest::After, ['2026-12-27 17:00:00']));
        self::assertSame([$this->block], $this->found(BookingFact::End, FactTest::After, ['2027-03-28 03:00:00']));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::CreatedAt, FactTest::From, ['2026-12-01 08:00:00']));
        self::assertSame([$this->concert], $this->found(BookingFact::LastChangedAt, FactTest::After, ['2026-12-01 08:00:00']));

        self::assertSame([$this->concert], $this->found(BookingFact::Duration, FactTest::Is, [120]));
        self::assertSame([$this->repeat], $this->found(BookingFact::Duration, FactTest::Before, [120]));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Duration, FactTest::After, [120]));
        self::assertSame([$this->concert, $this->rental, $this->block], $this->found(BookingFact::Duration, FactTest::From, [120]));

        self::assertSame([$this->concert], $this->found(BookingFact::ContactInternalOnly, FactTest::Is, [true]));
        self::assertSame([$this->repeat, $this->rental, $this->block], $this->found(BookingFact::ContactInternalOnly, FactTest::Is, [false]));
        self::assertSame([$this->concert], $this->found(BookingFact::NoticeBoard, FactTest::Is, [true]));
        self::assertSame([$this->rental], $this->found(BookingFact::LocalPress, FactTest::Is, [true]));
    }

    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-023')]
    public function test_what_is_kept_beside_a_booking(): void
    {
        $others = [$this->repeat, $this->rental, $this->block];
        foreach ([
            [BookingFact::Contributors, 13],
            [BookingFact::RoleHolders, 14],
            [BookingFact::ServiceResponsibles, 15],
            [BookingFact::Parishes, $this->parish],
            [BookingFact::Equipment, $this->beamer],
            [BookingFact::PublicationAreas, $this->area],
            [BookingFact::DocumentTypes, 'pdf'],
        ] as [$fact, $value]) {
            self::assertSame([$this->concert], $this->found($fact, FactTest::Is, [$value, 999_999]), $fact->value);
            self::assertSame([], $this->found($fact, FactTest::Is, [999_999]), $fact->value);
            self::assertSame($others, $this->found($fact, FactTest::IsEmpty), $fact->value);
        }
        self::assertSame([$this->concert], $this->found(BookingFact::Rooms, FactTest::Is, [$this->saal]));
        self::assertSame([$this->concert, $this->rental], $this->found(BookingFact::Rooms, FactTest::Is, [$this->saal, $this->keller]));
        self::assertSame([$this->concert, $this->rental], $this->found(BookingFact::Buildings, FactTest::Is, [$this->building]));
        self::assertSame([$this->repeat, $this->block], $this->found(BookingFact::Buildings, FactTest::IsEmpty));
        self::assertSame([$this->concert], $this->found(BookingFact::RoomGroups, FactTest::Is, [$this->group]));
        self::assertSame([$this->repeat, $this->block], $this->found(BookingFact::RoomGroups, FactTest::IsEmpty));
        // A role without a person is an assignment in that role, but nobody holds it.
        self::assertSame([$this->concert], $this->found(BookingFact::Roles, FactTest::Is, [$this->role]));
        self::assertSame([$this->repeat], $this->found(BookingFact::Roles, FactTest::Is, [$this->otherRole]));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::Roles, FactTest::IsEmpty));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::Services, FactTest::Is, [$this->service]));
        // The holders of one role only.
        self::assertSame([$this->concert], $this->found(BookingFact::RoleHolders, FactTest::Is, [14], $this->role));
        self::assertSame([], $this->found(BookingFact::RoleHolders, FactTest::Is, [14], $this->otherRole));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $this->found(BookingFact::RoleHolders, FactTest::IsEmpty, [], $this->otherRole));
    }

    #[Requirement('FR-SRC-023')]
    public function test_open_recorded_conflicts_count_for_both_bookings_and_resolved_ones_for_none(): void
    {
        self::assertSame([$this->concert, $this->rental], $this->found(BookingFact::RoomConflicts, FactTest::Is, ['soft']));
        self::assertSame([], $this->found(BookingFact::RoomConflicts, FactTest::Is, ['tight']));
        self::assertSame([$this->repeat, $this->block], $this->found(BookingFact::RoomConflicts, FactTest::IsEmpty));
        self::assertSame([$this->concert, $this->repeat], $this->found(BookingFact::EquipmentConflicts, FactTest::Is, ['tight', 'taken']));
        self::assertSame([$this->rental, $this->block], $this->found(BookingFact::EquipmentConflicts, FactTest::IsEmpty));
    }

    #[Requirement('FR-LST-005')]
    #[Requirement('FR-LST-008')]
    public function test_conditions_nest_and_a_booking_is_found_once(): void
    {
        $sunday = BookingCondition::test(BookingFact::Weekday, FactTest::Is, [7]);
        $event = BookingCondition::test(BookingFact::Kind, FactTest::Is, ['event']);
        $confirmed = BookingCondition::test(BookingFact::Status, FactTest::Is, ['confirmed']);

        self::assertSame([$this->concert, $this->repeat], $this->meeting(BookingCondition::all($sunday, $event)));
        self::assertSame([$this->concert, $this->repeat, $this->rental], $this->meeting(BookingCondition::any($sunday, $event, $confirmed)));
        self::assertSame([$this->repeat, $this->block], $this->meeting(BookingCondition::any(BookingCondition::all($event, BookingCondition::not($confirmed)), BookingCondition::not($sunday))));
        self::assertSame([$this->rental], $this->meeting(BookingCondition::all($sunday, BookingCondition::not(BookingCondition::any($event, $confirmed)))));
    }

    #[Requirement('NFR-PERF-013')]
    #[Requirement('FR-LST-003')]
    public function test_the_order_ends_with_start_and_identifier_and_pages_do_not_overlap(): void
    {
        $twin = $this->booking(['title' => 'Zwilling', 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 18:00:00']);
        $all = new BookingQuery(BookingKind::cases(), BookingCondition::all());

        self::assertSame([$this->concert, $twin, $this->repeat, $this->rental, $this->block], $this->search->page($all, 0, 50));
        self::assertSame([$this->concert, $twin], $this->search->page($all, 0, 2));
        self::assertSame([$this->repeat, $this->rental], $this->search->page($all, 2, 2));
        self::assertSame([$this->block], $this->search->page($all, 4, 2));
        self::assertSame([], $this->search->page($all, 6, 2));
        self::assertSame([], $this->search->page($all, 0, 0));
        self::assertSame([$this->concert, $twin], $this->search->page($all, -3, 2));

        $byKind = new BookingQuery(BookingKind::cases(), BookingCondition::all(), [new BookingOrder(BookingFact::Kind, true)]);
        self::assertSame([$this->rental, $this->concert, $twin, $this->repeat, $this->block], $this->search->page($byKind, 0, 50));
        $byTitle = new BookingQuery([BookingKind::Event], BookingCondition::all(), [new BookingOrder(BookingFact::Status), new BookingOrder(BookingFact::Title, true)]);
        // The twin has no status: what is empty comes last (ADR-0080 item 3).
        self::assertSame([$this->concert, $this->repeat, $twin], $this->search->page($byTitle, 0, 50));
    }

    #[Requirement('FR-SRC-020')]
    public function test_every_fact_takes_every_test_that_fits_it_and_refuses_the_others(): void
    {
        foreach (BookingFact::cases() as $fact) {
            foreach (FactTest::cases() as $test) {
                $value = match ($fact->shape()) {
                    FactShape::Instant => '2026-12-20 17:00:00',
                    FactShape::Number => 60,
                    FactShape::Flag => true,
                    FactShape::Text => 'a',
                    default => 1,
                };
                $values = $test === FactTest::IsEmpty ? [] : [$value];
                if (! $test->fits($fact->shape())) {
                    try {
                        BookingCondition::test($fact, $test, $values);
                        self::fail("{$fact->value} took {$test->value}.");
                    } catch (InvalidArgumentException) {
                        continue;
                    }
                }
                $query = new BookingQuery(BookingKind::cases(), BookingCondition::test($fact, $test, $values));
                self::assertSame($this->search->count($query), count($this->search->page($query, 0, 50)), "{$fact->value} {$test->value}");
            }
        }
    }

    public function test_a_test_refuses_values_of_the_wrong_number_or_kind(): void
    {
        foreach ([
            [BookingFact::Title, FactTest::Contains, []],
            [BookingFact::Title, FactTest::Contains, ['a', 'b']],
            [BookingFact::Title, FactTest::Is, []],
            [BookingFact::Title, FactTest::IsEmpty, ['a']],
            [BookingFact::Title, FactTest::Is, [1]],
            [BookingFact::Title, FactTest::Is, ['']],
            [BookingFact::Status, FactTest::Is, [true]],
            [BookingFact::Status, FactTest::Is, ['']],
            [BookingFact::Start, FactTest::Before, ['2026-12-20']],
            [BookingFact::Start, FactTest::Before, [20261220]],
            [BookingFact::Duration, FactTest::Is, ['60']],
            [BookingFact::NoticeBoard, FactTest::Is, [1]],
            [BookingFact::Rooms, FactTest::Is, [false]],
        ] as [$fact, $test, $values]) {
            try {
                BookingCondition::test($fact, $test, $values);
                self::fail("{$fact->value} {$test->value} took ".json_encode($values));
            } catch (InvalidArgumentException $refusal) {
                self::assertStringContainsString($fact->value, $refusal->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        BookingCondition::test(BookingFact::Rooms, FactTest::Is, [1], 3);
    }

    #[Requirement('FR-LST-003')]
    public function test_a_ranking_orders_by_the_position_of_the_value_and_leaves_the_others_last(): void
    {
        $page = fn (BookingOrder ...$order): array => $this->search->page(new BookingQuery(BookingKind::cases(), BookingCondition::all(), array_values($order)), 0, 50);

        self::assertSame([$this->rental, $this->concert, $this->repeat, $this->block], $page(new BookingOrder(BookingFact::Kind, false, ['rental', 'event'])));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Kind, true, ['rental', 'event'])));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Kind, false, [])));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Organizer)));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Organizer, true)));

        // Several values: the first of them in the ranking decides, in both directions.
        DB::table('booking_rooms')->insert(['booking_id' => $this->repeat, 'room_id' => $this->keller]);
        DB::table('booking_rooms')->insert(['booking_id' => $this->repeat, 'room_id' => $this->saal]);
        $rooms = [$this->keller, $this->saal];
        self::assertSame([$this->repeat, $this->rental, $this->concert, $this->block], $page(new BookingOrder(BookingFact::Rooms, false, $rooms)));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Rooms, true, $rooms)));
        self::assertSame([$this->concert, $this->repeat, $this->rental, $this->block], $page(new BookingOrder(BookingFact::Rooms, false, [$this->saal])));
        // A second level decides among bookings of one rank.
        self::assertSame([$this->rental, $this->repeat, $this->concert, $this->block], $page(new BookingOrder(BookingFact::Rooms, false, $rooms), new BookingOrder(BookingFact::Start, true)));
    }

    public function test_bookings_are_not_ordered_by_what_is_worked_out_or_by_a_set_without_a_ranking(): void
    {
        foreach ([BookingFact::Rooms, BookingFact::SeriesPosition, BookingFact::Weekday, BookingFact::RoomConflicts, BookingFact::EquipmentConflicts] as $fact) {
            try {
                new BookingOrder($fact);
                self::fail($fact->value);
            } catch (InvalidArgumentException $refusal) {
                self::assertStringContainsString($fact->value, $refusal->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new BookingOrder(BookingFact::Weekday, false, [1]);
    }

    public function test_an_order_keeps_its_direction_and_its_ranking(): void
    {
        self::assertTrue((new BookingOrder(BookingFact::Start, true))->descending);
        self::assertSame([3, 1], (new BookingOrder(BookingFact::Rooms, false, [3, 1]))->ranking);
    }

    /**
     * @param  list<BookingFact>  $facts
     * @return list<array{int|string|null, int, int}> value, bookings and days
     */
    private function tallied(array $facts, ?int $qualifier = null): array
    {
        return array_map(
            static fn (BookingTally $line): array => [$line->value, $line->bookings, $line->days],
            $this->search->tally(new BookingQuery(BookingKind::cases(), BookingCondition::all()), $facts, $qualifier),
        );
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-053')]
    public function test_a_tally_counts_bookings_and_the_local_days_they_occupy_by_value(): void
    {
        // Sunday 20 December 10:00 until midnight after Monday, local time: two days, not three.
        $long = $this->booking(['title' => 'Einkehrtage', 'starts_at' => '2026-12-20 09:00:00', 'ends_at' => '2026-12-21 23:00:00', 'status' => 'planned']);

        // Two bookings on the same day are one day; the highest number of bookings comes first.
        self::assertSame([['event', 3, 3], ['blocked_period', 1, 1], ['rental', 1, 1]], $this->tallied([BookingFact::Kind]));
        self::assertSame([[null, 2, 2], ['planned', 2, 3], ['confirmed', 1, 1]], $this->tallied([BookingFact::Status]));
        // A booking without a value counts for none; a value kept beside the booking counts once.
        self::assertSame([[null, 3, 4], [$this->saal, 1, 1], [$this->keller, 1, 1]], $this->tallied([BookingFact::Rooms]));
        // An instant is counted by its local day: the rental starts on Sunday in Zurich.
        self::assertContains(['2027-03-28', 1, 1], $this->tallied([BookingFact::Start]));
        self::assertContains(['2027-07-05', 1, 1], $this->tallied([BookingFact::End]));
        self::assertSame([[7, 4, 4], [1, 1, 1]], $this->tallied([BookingFact::Weekday]));
        self::assertContains([120, 1, 1], $this->tallied([BookingFact::Duration]));
        self::assertContains(['Adventskonzert', 1, 1], $this->tallied([BookingFact::Title]));
        self::assertContains([null, 4, 5], $this->tallied([BookingFact::Topic]));
        self::assertSame([[0, 4, 5], [1, 1, 1]], $this->tallied([BookingFact::NoticeBoard]));
        self::assertSame([['none', 3, 4], ['first', 1, 1], ['member', 1, 1]], $this->tallied([BookingFact::SeriesPosition]));
        self::assertSame([[null, 3, 4], ['soft', 2, 2]], $this->tallied([BookingFact::RoomConflicts]));
        self::assertSame([$long], array_values(array_diff($this->meeting(BookingCondition::all()), [$this->concert, $this->repeat, $this->rental, $this->block])));
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-058')]
    public function test_a_tally_over_several_facts_counts_each_value_once_and_hides_an_internal_contact(): void
    {
        $involved = [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles];

        // The organizer of the concert is an internal contact only.
        self::assertSame([[null, 3, 3], [13, 1, 1], [14, 1, 1], [15, 1, 1]], $this->tallied($involved));
        self::assertSame([[null, 4, 4]], $this->tallied([BookingFact::Organizer]));
        DB::table('bookings')->where('id', $this->concert)->update(['contact_internal_only' => false]);
        self::assertSame([[null, 3, 3], [11, 1, 1]], $this->tallied([BookingFact::Organizer]));
        self::assertSame([[null, 3, 3], [14, 1, 1]], $this->tallied([BookingFact::RoleHolders], $this->role));
        self::assertSame([[null, 4, 4]], $this->tallied([BookingFact::RoleHolders], $this->otherRole));
        // The query narrows the tally as it narrows the result.
        $events = new BookingQuery([BookingKind::Event], BookingCondition::test(BookingFact::Status, FactTest::Is, ['planned']));
        self::assertEquals([new BookingTally($this->service, 1, 1)], $this->search->tally($events, [BookingFact::Services]));
        self::assertSame([], $this->search->tally($events, []));
        self::assertSame([], $this->search->tally(new BookingQuery([], BookingCondition::all()), [BookingFact::Kind]));
    }

    #[Requirement('FR-LST-052')]
    public function test_a_tally_counts_stored_values_that_are_merged_as_one(): void
    {
        $saal = DB::table('booking_rooms')->where('booking_id', $this->concert)->value('room_id');
        $conflict = ['booking_id' => $this->repeat, 'other_booking_id' => $this->concert, 'resource_kind' => 'room', 'resource_id' => $saal, 'other_resource_id' => $saal, 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 19:00:00', 'detected_at' => '2026-12-01 08:00:00', 'detected_by' => 5, 'resolved_at' => null];
        DB::table('booking_conflicts')->insert([['open_key' => 'c', 'type' => 'taken'] + $conflict, ['open_key' => 'd', 'type' => 'coupled'] + $conflict]);
        $all = new BookingQuery(BookingKind::cases(), BookingCondition::all());
        $tally = static fn (array $lines): array => array_map(static fn (BookingTally $line): array => [$line->value, $line->bookings, $line->days], $lines);

        // The concert and its repeat each have two conflicts that count as one grave one.
        self::assertSame([['hard', 2, 2], ['soft', 2, 2], [null, 1, 1]], $tally($this->search->tally($all, [BookingFact::RoomConflicts], null, ['taken' => 'hard', 'coupled' => 'hard'])));
        self::assertSame([['coupled', 2, 2], ['soft', 2, 2], ['taken', 2, 2], [null, 1, 1]], $tally($this->search->tally($all, [BookingFact::RoomConflicts])));
    }

    #[Requirement('FR-LST-017')]
    public function test_the_values_of_facts_are_read_for_the_bookings_asked_for(): void
    {
        $asked = [$this->concert, $this->repeat, $this->rental];

        self::assertSame([$this->concert => ['first'], $this->repeat => ['member'], $this->rental => ['none']], $this->search->values($asked, [BookingFact::SeriesPosition]));
        self::assertSame([$this->concert => ['soft'], $this->rental => ['soft']], $this->search->values($asked, [BookingFact::RoomConflicts]));
        self::assertSame([$this->concert => ['tight'], $this->repeat => ['tight']], $this->search->values($asked, [BookingFact::EquipmentConflicts]));
        self::assertSame([$this->concert => [7], $this->repeat => [7], $this->rental => [7]], $this->search->values($asked, [BookingFact::Weekday]));
        self::assertSame([$this->rental => [$this->keller]], $this->search->values([$this->rental, $this->block], [BookingFact::Rooms]));
        self::assertSame([$this->concert => [14]], $this->search->values($asked, [BookingFact::RoleHolders], $this->role));
        self::assertSame([$this->concert => [13, 14, 15]], $this->search->values($asked, [BookingFact::Organizer, BookingFact::Contributors, BookingFact::RoleHolders, BookingFact::ServiceResponsibles]));
        self::assertSame([$this->concert => ['2026-12-20'], $this->rental => ['2027-03-28']], $this->search->values([$this->concert, $this->rental], [BookingFact::Start]));
        self::assertSame([$this->concert => ['pdf']], $this->search->values($asked, [BookingFact::DocumentTypes]));
        self::assertSame([], $this->search->values([], [BookingFact::Kind]));
        self::assertSame([], $this->search->values($asked, []));
    }

    #[Requirement('FR-PUB-049')]
    #[Requirement('FR-PUB-051')]
    #[Requirement('FR-PUB-056')]
    #[Requirement('FR-PUB-058')]
    public function test_the_channels_and_the_website_publication_state_of_a_booking(): void
    {
        $catalogs = $this->app->make(BookingCatalogs::class);
        $bulletin = $catalogs->addEntry(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $poster = $catalogs->addEntry(CatalogKind::AdvertisingChannel, 'Plakat');
        self::assertIsInt($bulletin);
        self::assertIsInt($poster);
        DB::table('booking_print_channels')->insert(['booking_id' => $this->concert, 'print_channel_id' => $bulletin]);
        DB::table('booking_advertising_channels')->insert(['booking_id' => $this->rental, 'advertising_channel_id' => $poster]);
        self::assertSame([$this->concert], $this->found(BookingFact::PrintChannels, FactTest::Is, [$bulletin]));
        self::assertSame([$this->rental], $this->found(BookingFact::AdvertisingChannels, FactTest::Is, [$poster]));
        self::assertSame([$this->concert, $this->repeat, $this->block], $this->found(BookingFact::AdvertisingChannels, FactTest::IsEmpty));

        // The concert is ready, the repeat has no area, the rental waits for its room, the block is never published.
        DB::table('bookings')->whereIn('id', [$this->concert, $this->repeat, $this->rental, $this->block])->update(['publish_website' => true]);
        DB::table('bookings')->where('id', $this->rental)->update(['room_approval' => 'not_approved']);
        DB::table('booking_publication_areas')->insert(['booking_id' => $this->rental, 'publication_area_id' => $this->area]);
        $states = [$this->concert => ['ready'], $this->repeat => ['no_area'], $this->rental => ['approval_outstanding'], $this->block => ['not_flagged']];
        self::assertSame($states, $this->search->values(array_keys($states), [BookingFact::WebPublication]));
        self::assertSame([$this->rental], $this->found(BookingFact::WebPublication, FactTest::Is, ['approval_outstanding']));

        // The rule applies from the moment it is turned off (FR-ADM-028 criterion 3).
        DB::table('settings')->insert(['key' => 'publishing.room_approval_required', 'value' => '0', 'updated_at' => '2026-12-01 08:00:00']);
        self::assertSame([$this->rental => ['ready']], $this->search->values([$this->rental], [BookingFact::WebPublication]));
        DB::table('bookings')->where('id', $this->concert)->update(['status' => 'cancelled']);
        self::assertSame([$this->concert => ['not_flagged']], $this->search->values([$this->concert], [BookingFact::WebPublication]));
    }
}
