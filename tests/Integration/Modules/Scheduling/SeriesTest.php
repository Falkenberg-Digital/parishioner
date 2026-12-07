<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\Series;
use App\Modules\Scheduling\Contracts\SeriesChange;
use App\Modules\Scheduling\Contracts\SeriesDate;
use App\Modules\Scheduling\Contracts\SeriesProblem;
use App\Modules\Scheduling\Contracts\SeriesRecord;
use App\Modules\Scheduling\Domain\SeriesRules;
use App\Modules\Scheduling\Infrastructure\SeriesTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use App\Platform\Time\Zones;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Recurring series on the booking record (ADR-0058). */
#[CoversClass(SeriesTable::class)]
#[UsesClass(SeriesRules::class)]
final class SeriesTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private Series $series;

    private FrozenClock $clock;

    private int $martin;

    private int $baden;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->bookings = $this->app->make(Bookings::class);
        $this->series = $this->app->make(Series::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        self::assertIsInt($baden);
        $this->baden = $baden;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        [$this->saal, $this->foyer] = [$saal, $foyer];
        $this->account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
    }

    /** @param list<Grant> $grants */
    private function account(array $grants): int
    {
        $account = AccountFactory::new()->create();
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account->id;
    }

    /** @param array<string, mixed> $changes */
    private function event(array $changes = []): int
    {
        $id = $this->bookings->create(new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Chorprobe',
            'start' => '2027-03-21 10:00',
            'end' => '2027-03-21 11:30',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'description' => 'Im Saal',
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ]), $this->account);
        self::assertIsInt($id);

        return $id;
    }

    private function booking(int $id): Booking
    {
        return $this->bookings->find($id) ?? self::fail("No booking {$id}.");
    }

    private function local(DateTimeImmutable $instant): string
    {
        return substr(Zones::wallTime($instant, 'Europe/Zurich'), 0, 16);
    }

    /** @return list<array{string, string}> */
    private static function outcomes(?SeriesRecord $record): array
    {
        self::assertNotNull($record);

        return array_map(static fn (SeriesDate $date): array => [$date->date, $date->outcome->value], $record->dates);
    }

    #[Requirement('FR-SER-006')]
    #[Requirement('FR-SER-008')]
    public function test_calculating_a_rule_writes_nothing_and_is_refused_for_other_kinds(): void
    {
        $source = $this->event();
        self::assertSame(['2027-03-21', '2027-03-28', '2027-04-04'], $this->series->calculate($source, 7, '2027-04-10'));
        self::assertSame(SeriesProblem::LastDate, $this->series->calculate($source, 7, '2027-03-21'));
        self::assertSame(SeriesProblem::Interval, $this->series->calculate($source, 0, '2027-04-10'));
        self::assertSame(1, DB::table('bookings')->count());

        $rental = $this->bookings->create(new BookingDraft(BookingKind::Rental, 'Geburtstag', '2027-03-21 14:00', '2027-03-21 16:00', rentalStatus: $this->catalogId(RentalStatus::Requested), externalPartyName: 'Familie Huber', parishes: [$this->martin]), $this->account);
        self::assertIsInt($rental);
        self::assertSame(SeriesProblem::NotEvent, $this->series->calculate($rental, 7, '2027-04-10'));
    }

    #[Requirement('FR-SER-009')]
    #[Requirement('FR-SER-011')]
    #[Requirement('FR-SER-014')]
    #[Requirement('FR-SER-021')]
    #[Requirement('FR-SER-022')]
    public function test_the_edited_list_is_generated_at_the_source_wall_time_across_daylight_saving(): void
    {
        $source = $this->event(['contributors' => [$this->anna]]);
        $creator = $this->account([new Grant(Permission::CreateBookings, [$this->martin])]);

        $id = $this->series->create($source, 7, '2027-04-11', ['2027-04-11', '2027-03-21', '2027-03-29', '2027-04-04'], $creator);

        self::assertIsInt($id);
        self::assertSame([$id => $this->booking($source)->title], $this->series->titles());
        $record = $this->series->find($id);
        self::assertSame(
            [['2027-04-11', 'created'], ['2027-03-21', 'created'], ['2027-03-29', 'created'], ['2027-04-04', 'created'], ['2027-03-28', 'removed']],
            self::outcomes($record),
            'The list keeps its order, and the rule date the user replaced is removed.',
        );
        self::assertNotNull($record);
        self::assertSame($source, $record->dates[1]->booking, 'The source is the occurrence of its own date.');
        $occurrences = array_map($this->booking(...), $record->occurrences);
        self::assertSame(
            [['2027-03-21 10:00', '2027-03-21 11:30'], ['2027-03-29 10:00', '2027-03-29 11:30'], ['2027-04-04 10:00', '2027-04-04 11:30'], ['2027-04-11 10:00', '2027-04-11 11:30']],
            array_map(fn (Booking $b): array => [$this->local($b->startsAt), $this->local($b->endsAt)], $occurrences),
            'Every occurrence keeps 10:00 local time on both sides of the change to summer time.',
        );
        self::assertSame('2027-03-21 09:00', $occurrences[0]->startsAt->format('Y-m-d H:i'));
        self::assertSame('2027-03-29 08:00', $occurrences[1]->startsAt->format('Y-m-d H:i'));
        foreach (array_slice($occurrences, 1) as $occurrence) {
            self::assertSame([$id, 'Chorprobe', 'Im Saal', [$this->martin], [$this->saal], [$this->anna], $creator, EventStatus::Confirmed], [$occurrence->series, $occurrence->title, $occurrence->description, $occurrence->parishes, $occurrence->rooms, $occurrence->contributors, $occurrence->createdBy, $occurrence->status]);
        }
        self::assertSame('2027-03-29', $occurrences[1]->seriesDate);
    }

    #[Requirement('FR-SER-012')]
    #[Requirement('FR-SER-013')]
    public function test_a_hard_conflict_refuses_its_date_and_a_soft_one_is_created_with_its_warning(): void
    {
        $source = $this->event();
        $taken = $this->event(['title' => 'Konzert', 'start' => '2027-03-28 09:00', 'end' => '2027-03-28 12:00']);
        $planned = $this->event(['title' => 'Vielleicht', 'start' => '2027-04-04 10:30', 'end' => '2027-04-04 12:00', 'status' => EventStatus::Planned]);

        $id = $this->series->create($source, 7, '2027-04-04', ['2027-03-21', '2027-03-28', '2027-04-04'], $this->account);

        self::assertIsInt($id);
        $record = $this->series->find($id);
        self::assertNotNull($record);
        self::assertSame([['2027-03-21', 'created'], ['2027-03-28', 'refused'], ['2027-04-04', 'created']], self::outcomes($record));
        $refused = $record->dates[1];
        self::assertSame([null, ['rooms' => BookingProblem::Conflict], ObstacleType::Taken, $this->saal, $taken], [$refused->booking, $refused->problems, $refused->obstacles[0]->type, $refused->obstacles[0]->resource, $refused->obstacles[0]->booking]);
        $warned = $record->dates[2];
        self::assertSame([ObstacleType::Soft, $planned], [$warned->obstacles[0]->type, $warned->obstacles[0]->booking]);
        self::assertSame([[$this->saal], '2027-03-28 09:00'], [$this->booking($taken)->rooms, $this->local($this->booking($taken)->startsAt)], 'Generation changes no other booking.');
    }

    #[Requirement('FR-SER-019')]
    #[Requirement('FR-SER-011')]
    public function test_a_series_is_extended_by_dates_it_does_not_have_and_only_by_those_who_may_create(): void
    {
        $id = $this->series->create($this->event(), 7, '2027-03-28', ['2027-03-21', '2027-03-28'], $this->account);
        self::assertIsInt($id);

        self::assertSame(SeriesProblem::DateTaken, $this->series->extend($id, ['2027-03-28', '2027-04-04'], $this->account));
        self::assertSame(SeriesProblem::NotPermitted, $this->series->extend($id, ['2027-04-04'], $this->account([new Grant(Permission::CreateBookings, [$this->baden])])));
        self::assertNull($this->series->extend($id, ['2027-04-04', '2027-04-11'], $this->account));

        self::assertSame([['2027-03-21', 'created'], ['2027-03-28', 'created'], ['2027-04-04', 'created'], ['2027-04-11', 'created']], self::outcomes($this->series->find($id)));
        self::assertCount(4, $this->series->find($id)?->occurrences ?? []);
        self::assertCount(1, $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.series-extended'), 1, 10)->records);
    }

    #[Requirement('FR-SER-022')]
    public function test_generating_needs_the_create_permission_for_every_parish_of_the_source(): void
    {
        $source = $this->event();
        $first = $this->series->create($source, 7, '2027-03-28', ['2027-03-21', '2027-03-28'], $this->account);
        self::assertIsInt($first);
        self::assertSame(SeriesProblem::InSeries, $this->series->create($source, 7, '2027-04-04', ['2027-04-04'], $this->account), 'An occurrence starts no second series.');
        $source = $this->event(['start' => '2027-05-02 10:00', 'end' => '2027-05-02 11:30']);
        $elsewhere = $this->account([new Grant(Permission::CreateBookings, [$this->baden])]);

        self::assertFalse($this->series->mayGenerate($this->booking($source), $elsewhere));
        self::assertSame(SeriesProblem::NotPermitted, $this->series->create($source, 7, '2027-05-16', ['2027-05-09'], $elsewhere));
        self::assertSame(SeriesProblem::DuplicateDate, $this->series->create($source, 7, '2027-05-16', ['2027-05-09', '2027-05-09'], $this->account));
        self::assertSame(1, DB::table('booking_series')->count(), 'Nothing is stored for a refusal.');
    }

    #[Requirement('FR-SER-014')]
    #[Requirement('FR-SER-017')]
    #[Requirement('FR-SER-018')]
    public function test_an_edited_occurrence_stays_in_its_series_and_only_detaching_takes_it_out(): void
    {
        $id = $this->series->create($this->event(), 7, '2027-04-04', ['2027-03-21', '2027-03-28', '2027-04-04'], $this->account);
        self::assertIsInt($id);
        $second = $this->series->find($id)?->dates[1]->booking ?? self::fail('No occurrence.');

        $moved = $this->bookings->update($second, new BookingDraft(BookingKind::Event, 'Chorprobe', '2027-03-30 10:00', '2027-03-30 11:30', status: EventStatus::Confirmed, organizer: $this->anna, parishes: [$this->martin], rooms: [$this->saal]), $this->account);
        self::assertNull($moved);
        self::assertSame([$id, '2027-03-28'], [$this->booking($second)->series, $this->booking($second)->seriesDate], 'The occurrence keeps its series and the date the rule gave it.');

        self::assertFalse($this->series->detach($second, $this->account([new Grant(Permission::CreateBookings)])));
        self::assertTrue($this->series->detach($second, $this->account));
        self::assertSame([null, null], [$this->booking($second)->series, $this->booking($second)->seriesDate]);
        self::assertCount(2, $this->series->find($id)?->occurrences ?? []);
    }

    #[Requirement('FR-SER-017')]
    #[Requirement('FR-SER-020')]
    public function test_a_series_wide_change_and_a_cancellation_reach_only_future_occurrences(): void
    {
        $source = $this->event(['start' => '2026-12-06 10:00', 'end' => '2026-12-06 11:30']);
        $id = $this->series->create($source, 7, '2026-12-27', ['2026-12-06', '2026-12-13', '2026-12-20', '2026-12-27'], $this->account);
        self::assertIsInt($id);
        $this->clock->advance(new DateInterval('P8D'));
        [$past, $next] = [$source, $this->series->find($id)?->dates[1]->booking ?? 0];

        $changes = $this->series->applyToFuture($next, new BookingDraft(BookingKind::Event, 'Chorprobe neu', '2026-12-13 18:00', '2026-12-13 19:00', status: EventStatus::Confirmed, organizer: $this->anna, parishes: [$this->martin], rooms: [$this->foyer]), $this->account);

        self::assertCount(2, $changes, 'The occurrence of 13 December has started, and the past stays as it was.');
        self::assertSame([null, null], array_map(static fn (SeriesChange $change) => $change->problems, $changes));
        $future = $this->series->future($id);
        self::assertSame(
            [['2026-12-20 18:00', 'Chorprobe neu', [$this->foyer]], ['2026-12-27 18:00', 'Chorprobe neu', [$this->foyer]]],
            array_map(fn (Booking $b): array => [$this->local($b->startsAt), $b->title, $b->rooms], $future),
        );
        self::assertSame(['Chorprobe', '2026-12-06 10:00'], [$this->booking($past)->title, $this->local($this->booking($past)->startsAt)]);

        $cancelled = $this->series->cancelFuture($id, $this->account([new Grant(Permission::CreateBookings)]));
        self::assertSame([BookingProblem::NotPermitted, BookingProblem::NotPermitted], array_map(static fn (SeriesChange $c) => $c->problems?->fields['parishes'] ?? null, $cancelled), 'Each refusal is named.');
        $this->series->cancelFuture($id, $this->account);
        self::assertSame([EventStatus::Cancelled, EventStatus::Cancelled], array_map(static fn (Booking $b) => $b->status, $this->series->future($id)));
        self::assertSame(EventStatus::Confirmed, $this->booking($next)->status);
    }

    private function holiday(CalendarDayKind $kind, string $day, string $label, ?int $parish = null): void
    {
        self::assertSame(1, $this->app->make(CalendarDays::class)->add($kind, $day, $day, $label, null, $parish, $this->account));
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-SER-010')]
    public function test_a_rule_skips_public_holidays_school_holidays_both_or_neither_from_the_tenants_calendar(): void
    {
        $source = $this->event();
        $this->holiday(CalendarDayKind::PublicHoliday, '2027-03-28', 'Ostern');
        $this->holiday(CalendarDayKind::SchoolHoliday, '2027-03-28', 'Frühlingsferien', $this->martin);
        $this->holiday(CalendarDayKind::SchoolHoliday, '2027-04-04', 'Frühlingsferien', $this->martin);
        $this->holiday(CalendarDayKind::SchoolHoliday, '2027-04-11', 'Ferien in Baden', $this->baden);

        self::assertSame(['2027-03-21', '2027-03-28', '2027-04-04', '2027-04-11'], $this->series->calculate($source, 7, '2027-04-11'));
        self::assertSame([], $this->series->skipped($source, 7, '2027-04-11', false, false));
        self::assertSame(['2027-03-21', '2027-04-04', '2027-04-11'], $this->series->calculate($source, 7, '2027-04-11', true));
        self::assertSame(['2027-03-28' => ['Ostern']], $this->series->skipped($source, 7, '2027-04-11', true, false));
        self::assertSame(['2027-03-21', '2027-04-11'], $this->series->calculate($source, 7, '2027-04-11', false, true));
        self::assertSame(['2027-03-21', '2027-04-11'], $this->series->calculate($source, 7, '2027-04-11', true, true), 'A holiday of another parish skips nothing.');
        self::assertSame(
            ['2027-03-28' => ['Ostern', 'Frühlingsferien'], '2027-04-04' => ['Frühlingsferien']],
            $this->series->skipped($source, 7, '2027-04-11', true, true),
            'A date that is both is skipped and reported once.',
        );
        self::assertSame([], $this->series->skipped($source, 0, '2027-04-11', true, true));
        self::assertSame(SeriesProblem::Interval, $this->series->calculate($source, 0, '2027-04-11', true, true));
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-SER-010')]
    public function test_a_series_keeps_which_dates_a_holiday_skipped_with_its_name_apart_from_removed_dates(): void
    {
        $source = $this->event();
        $this->holiday(CalendarDayKind::PublicHoliday, '2027-03-28', 'Ostern');
        $this->holiday(CalendarDayKind::SchoolHoliday, '2027-04-11', 'Frühlingsferien');

        $id = $this->series->create($source, 7, '2027-04-18', ['2027-03-21', '2027-04-18', '2027-04-11'], $this->account, true, true);
        self::assertIsInt($id);
        $record = $this->series->find($id);

        self::assertSame(
            [['2027-03-21', 'created'], ['2027-04-18', 'created'], ['2027-04-11', 'created'], ['2027-03-28', 'skipped'], ['2027-04-04', 'removed']],
            self::outcomes($record),
            'A holiday date the user put back is generated; one the user took out is removed, not skipped.',
        );
        self::assertSame([true, true], [$record?->skipPublicHolidays, $record?->skipSchoolHolidays]);
        self::assertSame(['Ostern'], $record?->dates[3]->holidays);
        self::assertSame([], $record?->dates[4]->holidays);
        self::assertCount(3, $record?->occurrences ?? []);

        // The report keeps the name of the time when the calendar changes (ADR-0067 item 5).
        $days = $this->app->make(CalendarDays::class);
        $days->change($days->all()[0]->id, 'Ostersonntag', null, null, $this->account);
        self::assertSame(['Ostern'], $this->series->find($id)?->dates[3]->holidays);
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-SER-019')]
    public function test_dates_added_later_follow_the_holidays_of_the_time(): void
    {
        $source = $this->event();
        $id = $this->series->create($source, 7, '2027-03-28', ['2027-03-21', '2027-03-28'], $this->account, true);
        self::assertIsInt($id);
        $plain = $this->series->create($this->event(['title' => 'Bibelkreis', 'start' => '2027-03-22 19:00', 'end' => '2027-03-22 20:00', 'rooms' => []]), 7, '2027-03-29', ['2027-03-22', '2027-03-29'], $this->account);
        self::assertIsInt($plain);
        $this->holiday(CalendarDayKind::PublicHoliday, '2027-05-13', 'Auffahrt');
        $this->holiday(CalendarDayKind::SchoolHoliday, '2027-05-20', 'Pfingstferien');

        self::assertNull($this->series->extend($id, ['2027-05-13', '2027-05-20'], $this->account));
        self::assertNull($this->series->extend($plain, ['2027-05-13'], $this->account));

        self::assertSame([['2027-03-21', 'created'], ['2027-03-28', 'created'], ['2027-05-20', 'created'], ['2027-05-13', 'skipped']], self::outcomes($this->series->find($id)));
        self::assertSame(['Auffahrt'], $this->series->find($id)?->dates[3]->holidays);
        self::assertSame([['2027-03-22', 'created'], ['2027-03-29', 'created'], ['2027-05-13', 'created']], self::outcomes($this->series->find($plain)));
        self::assertSame([false, false], [$this->series->find($plain)?->skipPublicHolidays, $this->series->find($plain)?->skipSchoolHolidays]);
    }
}
