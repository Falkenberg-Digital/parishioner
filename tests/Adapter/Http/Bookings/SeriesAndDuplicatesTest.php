<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Bookings\SeriesController;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\Series;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Duplicating a booking and the pages of a series (FR-SER, ADR-0058). */
#[CoversClass(BookingsController::class)]
#[CoversClass(SeriesController::class)]
final class SeriesAndDuplicatesTest extends TestCase
{
    use TenantDatabases;

    private int $martin;

    private int $baden;

    private int $anna;

    private int $saal;

    private int $source;

    private Account $organizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        [$this->martin, $this->baden] = [$martin, $baden];
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $this->saal = $saal;
        $this->organizer = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)], $this->anna);
        $source = $this->bookings()->create(new BookingDraft(BookingKind::Event, 'Chorprobe', '2027-01-07 19:00', '2027-01-07 21:00', internalRemarks: 'Schlüssel beim Sakristan', status: EventStatus::Confirmed, organizer: $this->anna, parishes: [$martin], rooms: [$saal]), $this->organizer->id);
        self::assertIsInt($source);
        $this->source = $source;
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        parent::tearDown();
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, ?int $person = null): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create($person === null ? [] : ['person_id' => $person]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function bookings(): Bookings
    {
        return $this->app->make(Bookings::class);
    }

    /** @return list<Booking> */
    private function others(): array
    {
        return array_values(array_filter($this->bookings()->all(), fn (Booking $b): bool => $b->id !== $this->source));
    }

    #[Requirement('FR-SER-001')]
    #[Requirement('FR-SER-002')]
    #[Requirement('FR-SER-003')]
    #[Requirement('FR-SER-004')]
    #[Requirement('FR-SER-005')]
    public function test_a_creator_who_may_not_edit_the_source_duplicates_it_after_review_with_its_kept_documents(): void
    {
        $this->app->make(BookingDocuments::class)->add($this->source, SampleFiles::pdf(), 'Noten.pdf', DocumentAudience::Internal, 'Noten', $this->organizer->id);
        $this->app->make(BookingDocuments::class)->add($this->source, SampleFiles::pdf(), 'Plan.pdf', DocumentAudience::External, 'Plan', $this->organizer->id);
        $documents = $this->app->make(BookingDocuments::class)->of($this->source);
        $creator = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($creator);

        $this->get(route('bookings.show', $this->source))->assertInertia(fn (Assert $page) => $page->where('access.edit', false)->where('access.duplicate', true));
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page->where('result.bookings.0.duplicable', true));
        $this->get(route('bookings.duplicate', $this->source))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/BookingForm')
            ->where('booking.title', 'Chorprobe')
            ->where('booking.start', '2027-01-07T19:00')
            ->where('booking.internal_remarks', '')
            ->where('booking.rooms', [$this->saal])
            ->where('duplicate.source', $this->source)
            ->has('duplicate.documents', 2));
        self::assertCount(1, $this->bookings()->all(), 'Opening the form writes nothing.');

        $this->post(route('bookings.store'), ['kind' => 'event', 'title' => 'Chorprobe extra', 'start' => '2027-01-14T19:00', 'end' => '2027-01-14T21:00', 'status' => 'confirmed', 'organizer' => $this->anna, 'parishes' => [$this->martin], 'rooms' => [$this->saal], 'source' => $this->source, 'documents' => [$documents[1]->id]])
            ->assertSessionHasNoErrors();

        [$copy] = $this->others();
        self::assertSame(['Chorprobe extra', $creator->id, null], [$copy->title, $copy->createdBy, $copy->series]);
        self::assertSame(['Plan'], array_map(static fn ($d): ?string => $d->label, $this->app->make(BookingDocuments::class)->of($copy->id)));
        self::assertSame('Chorprobe', $this->bookings()->find($this->source)?->title, 'The source does not change.');

        $this->actingAs($this->account([new Grant(Permission::CreateBookings, [$this->baden])]));
        $this->get(route('bookings.duplicate', $this->source))->assertOk();
        $this->actingAs($this->account([]));
        $this->get(route('bookings.duplicate', $this->source))->assertForbidden();
    }

    #[Requirement('FR-SER-006')]
    #[Requirement('FR-SER-008')]
    #[Requirement('FR-SER-013')]
    #[Requirement('FR-SER-015')]
    public function test_the_rule_is_calculated_on_the_form_and_the_edited_list_generated_into_a_series_view(): void
    {
        $this->actingAs($this->organizer);
        $this->get(route('bookings.show', $this->source))->assertInertia(fn (Assert $page) => $page->where('access.series', true)->where('series', null));
        $this->get(route('bookings.series.create', $this->source))->assertInertia(fn (Assert $page) => $page->component('bookings/SeriesForm')->where('dates', null)->where('source.date', '2027-01-07'));
        $this->get(route('bookings.series.create', [$this->source, 'interval' => 7, 'last' => '2027-01-28']))->assertInertia(fn (Assert $page) => $page
            ->where('dates', ['2027-01-07', '2027-01-14', '2027-01-21', '2027-01-28']));
        $this->get(route('bookings.series.create', [$this->source, 'interval' => 7, 'last' => '2027-01-01']))->assertInertia(fn (Assert $page) => $page
            ->where('dates', null)
            ->where('problem', ['field' => 'last', 'message' => __('series.problem.last_date')]));
        self::assertCount(1, $this->bookings()->all());

        $this->post(route('bookings.series.store', $this->source), ['interval' => 7, 'last' => '2027-01-28', 'dates' => ['2027-01-07', '2027-01-21', '2027-01-29']])
            ->assertSessionHasNoErrors();
        $id = $this->bookings()->find($this->source)?->series ?? self::fail('No series.');

        $this->get(route('series.show', $id))->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Series')
            ->where('series.interval', 7)
            ->where('series.origin.id', $this->source)
            ->has('occurrences', 3)
            ->where('dates.3', ['date' => '2027-01-14', 'outcome' => 'removed', 'booking' => null, 'reasons' => [], 'blockers' => []])
            ->where('dates.4.outcome', 'removed')
            ->where('mayExtend', true)
            ->where('future.count', 3));
        $this->get(route('bookings.show', $this->source))->assertInertia(fn (Assert $page) => $page->where('series', ['id' => $id, 'position' => 'first', 'date' => '2027-01-07'])->where('access.series', false));
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page->where('result.bookings.0.series', $id)->where('result.bookings.1.series', $id));

        $this->post(route('bookings.series.store', $this->source), ['interval' => 7, 'last' => '2027-01-28', 'dates' => ['2027-02-04']])->assertForbidden();
        $this->get(route('bookings.series.create', $this->source))->assertForbidden();
    }

    #[Requirement('FR-SER-016')]
    public function test_the_list_colours_by_single_booking_series_member_or_first_occurrence_from_its_address(): void
    {
        $this->actingAs($this->organizer);
        $this->post(route('bookings.series.store', $this->source), ['interval' => 7, 'last' => '2027-01-21', 'dates' => ['2027-01-07', '2027-01-14', '2027-01-21']])->assertSessionHasNoErrors();
        $single = $this->bookings()->create(new BookingDraft(BookingKind::Event, 'Vesper', '2027-01-10 17:00', '2027-01-10 18:00', status: EventStatus::Confirmed, organizer: $this->anna, parishes: [$this->martin]), $this->organizer->id);
        self::assertIsInt($single);

        $coloured = function (array $query): array {
            $colours = [];
            $this->get(route('bookings.index', $query))->assertOk()->assertInertia(function (Assert $page) use (&$colours): void {
                $result = $page->toArray()['props']['result'];
                $colours = ['rule' => $result['colour']['label'], 'rows' => array_map(static fn (array $row): string => $row['title'].': '.$row['colour']['token'].' '.$row['colour']['label'], $result['bookings'])];
            });

            return $colours;
        };

        // Without a rule in the address the list's own colours; the page offers the rules a reader may choose.
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page
            ->where('view.colour', '')
            ->where('result.colour.attribute', 'booking_kind')
            ->where('result.colours', fn ($rules): bool => collect($rules)->pluck('name')->intersect(['default', 'series', 'series_member'])->count() === 3));
        // By series: a single booking, a first occurrence and a further occurrence each stand apart.
        self::assertSame(
            ['rule' => __('criteria.attribute.series'), 'rows' => ['Chorprobe: 1 '.__('series.position.first'), 'Vesper: 3 '.__('series.position.none'), 'Chorprobe: 2 '.__('series.position.member'), 'Chorprobe: 2 '.__('series.position.member')]],
            $coloured(['colour' => 'series']),
        );
        // By series member: all occurrences of one series share a colour, a single booking has none.
        self::assertSame(
            ['rule' => __('lists.colour.series_member'), 'rows' => ['Chorprobe: 1 Chorprobe', 'Vesper: 0 '.__('lists.colour.none'), 'Chorprobe: 1 Chorprobe', 'Chorprobe: 1 Chorprobe']],
            $coloured(['colour' => 'series_member']),
        );
        // The rule stays in the address beside the rest of the view.
        $this->get(route('bookings.index', ['colour' => 'series_member', 'q' => 'Vesper']))->assertInertia(fn (Assert $page) => $page
            ->where('view.colour', 'series_member')
            ->where('result.total', 1));
        foreach (['weekday', 'single', 'first_occurrence', 'Series'] as $unknown) {
            $this->get(route('bookings.index', ['colour' => $unknown]))->assertBadRequest();
        }
        $this->get(route('bookings.index', ['colour' => ['series']]))->assertBadRequest();
        // The address of the booking list holds the view and nothing else.
        $this->get(route('bookings.index', ['status' => ['confirmed']]))->assertBadRequest();
    }

    #[Requirement('FR-SER-017')]
    #[Requirement('FR-SER-019')]
    #[Requirement('FR-SER-020')]
    #[Requirement('FR-SER-014')]
    public function test_a_series_is_changed_extended_cancelled_and_an_occurrence_detached_from_the_pages(): void
    {
        $editor = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $id = $this->app->make(Series::class)->create($this->source, 7, '2027-01-21', ['2027-01-07', '2027-01-14', '2027-01-21'], $editor->id);
        self::assertIsInt($id);
        $this->actingAs($editor);
        $second = $this->others()[0]->id;

        $this->get(route('bookings.edit', $second))->assertInertia(fn (Assert $page) => $page->where('inSeries', true));
        $this->put(route('bookings.update', $second), ['title' => 'Probe', 'start' => '2027-01-14T18:00', 'end' => '2027-01-14T20:00', 'status' => 'confirmed', 'organizer' => $this->anna, 'parishes' => [$this->martin], 'rooms' => [$this->saal], 'scope' => 'series'])
            ->assertRedirect(route('series.show', $id))
            ->assertInertiaFlash('toast.message', __('series.saved'));
        self::assertSame(['Probe', 'Probe', 'Probe'], array_map(static fn (Booking $b): string => $b->title, $this->app->make(Series::class)->future($id)));

        $this->post(route('series.extend', $id), ['dates' => ['2027-01-14']])->assertSessionHasErrors(['dates' => __('series.problem.date_taken')]);
        $this->post(route('series.extend', $id), ['dates' => ['2027-01-28']])->assertRedirect(route('series.show', $id));
        $this->actingAs($this->account([new Grant(Permission::CreateBookings, [$this->baden])]));
        $this->post(route('series.extend', $id), ['dates' => ['2027-02-04']])->assertForbidden();
        $this->post(route('bookings.detach', $second))->assertForbidden();

        $this->actingAs($editor);
        $this->post(route('series.cancel', $id))->assertSessionHasErrors('confirm');
        $this->post(route('series.cancel', $id), ['confirm' => '1'])->assertInertiaFlash('toast.message', __('series.cancelled'));
        self::assertSame([EventStatus::Cancelled], array_values(array_unique(array_map(static fn (Booking $b) => $b->status, $this->app->make(Series::class)->future($id)), SORT_REGULAR)));

        $this->post(route('bookings.detach', $second))->assertRedirect(route('bookings.show', $second));
        self::assertNull($this->bookings()->find($second)?->series);
        $this->get(route('series.show', 999))->assertNotFound();
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-SER-010')]
    public function test_the_form_skips_the_chosen_holidays_and_the_series_reports_each_with_its_name(): void
    {
        $days = $this->app->make(CalendarDays::class);
        $days->add(CalendarDayKind::PublicHoliday, '2027-01-14', '2027-01-14', 'Hilariustag', null, null, 1);
        $days->add(CalendarDayKind::SchoolHoliday, '2027-01-14', '2027-01-21', 'Sportferien', null, $this->martin, 1);
        $this->actingAs($this->organizer);
        $rule = [$this->source, 'interval' => 7, 'last' => '2027-01-28'];

        $this->get(route('bookings.series.create', $rule))->assertInertia(fn (Assert $page) => $page
            ->where('skip', ['public' => false, 'school' => false])
            ->where('skipped', [])
            ->has('dates', 4));
        $this->get(route('bookings.series.create', [...$rule, 'skip_public_holidays' => '1']))->assertInertia(fn (Assert $page) => $page
            ->where('skip', ['public' => true, 'school' => false])
            ->where('dates', ['2027-01-07', '2027-01-21', '2027-01-28'])
            ->where('skipped', [['date' => '2027-01-14', 'holidays' => ['Hilariustag']]]));
        $this->get(route('bookings.series.create', [...$rule, 'skip_public_holidays' => '1', 'skip_school_holidays' => '1']))->assertInertia(fn (Assert $page) => $page
            ->where('dates', ['2027-01-07', '2027-01-28'])
            ->where('skipped', [['date' => '2027-01-14', 'holidays' => ['Hilariustag', 'Sportferien']], ['date' => '2027-01-21', 'holidays' => ['Sportferien']]]));
        $this->get(route('bookings.series.create', [...$rule, 'skip_public_holidays' => 'often']))->assertSessionHasErrors('skip_public_holidays');

        $this->post(route('bookings.series.store', $this->source), ['interval' => 7, 'last' => '2027-01-28', 'dates' => ['2027-01-07', '2027-01-28'], 'skip_public_holidays' => '1', 'skip_school_holidays' => '0'])
            ->assertSessionHasNoErrors();
        $id = $this->bookings()->find($this->source)?->series ?? self::fail('No series.');

        $this->get(route('series.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('series.skipPublic', true)
            ->where('series.skipSchool', false)
            ->has('occurrences', 2)
            ->where('dates.2', ['date' => '2027-01-14', 'outcome' => 'skipped', 'booking' => null, 'reasons' => ['Hilariustag'], 'blockers' => []])
            ->where('dates.3', ['date' => '2027-01-21', 'outcome' => 'removed', 'booking' => null, 'reasons' => [], 'blockers' => []]));
    }
}
