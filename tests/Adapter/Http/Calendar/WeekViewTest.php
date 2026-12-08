<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Calendar;

use App\Adapters\Http\Calendar\CalendarContent;
use App\Adapters\Http\Calendar\CalendarController;
use App\Adapters\Http\Calendar\CalendarLists;
use App\Adapters\Http\Calendar\CalendarState;
use App\Adapters\Http\Settings\WeeklyAgendaController;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The week view of the calendar and the weekly agenda (ADR-0085): the address holds the state, the
 * list falls back as the record says, and the view shows what occupies its days.
 */
#[CoversClass(CalendarController::class)]
#[CoversClass(CalendarState::class)]
#[CoversClass(CalendarLists::class)]
#[CoversClass(CalendarContent::class)]
#[CoversClass(WeeklyAgendaController::class)]
final class WeekViewTest extends TestCase
{
    use TenantDatabases;

    private Authenticatable $reader;

    private int $martin;

    protected function setUp(): void
    {
        parent::setUp();
        // It is Thursday, 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->reader = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($this->id(), [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($this->reader);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $mine = DB::table('accounts')->where('id', $this->id())->value('person_id');
        self::assertIsInt($mine);
        $event = ['kind' => 'event', 'organizer' => $anna, 'status' => 'planned', 'parishes' => [$martin]];
        foreach ([
            [...$event, 'title' => 'Rorate', 'start' => '2026-12-08T06:30', 'end' => '2026-12-08T07:30', 'organizer' => $mine],
            [...$event, 'title' => 'Lager', 'start' => '2026-12-05T15:00', 'end' => '2026-12-08T11:00'],
            [...$event, 'title' => 'Bis Mitternacht', 'start' => '2026-12-13T22:00', 'end' => '2026-12-14T00:00'],
            [...$event, 'title' => 'Nächste Woche', 'start' => '2026-12-14T10:00', 'end' => '2026-12-14T11:00'],
            [...$event, 'title' => 'Abgesagt', 'start' => '2026-12-09T10:00', 'end' => '2026-12-09T11:00', 'status' => 'cancelled'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    private function id(): int
    {
        $id = $this->reader->getAuthIdentifier();
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function week(array $query = []): array
    {
        $props = [];
        $this->get(route('calendar.week', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('calendar/Week');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private static function titles(array $props): array
    {
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);

        return array_map(static fn (mixed $booking): string => is_array($booking) && is_string($booking['title']) ? $booking['title'] : '', $result['bookings']);
    }

    private function saved(string $name): int
    {
        $response = $this->post(route('lists.store'), ['name' => $name, 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['Rorate']]]])->assertSessionHasNoErrors();

        return (int) basename((string) $response->headers->get('Location'));
    }

    #[Requirement('FR-CAL-036')]
    #[Requirement('FR-CAL-025')]
    #[Requirement('FR-CAL-064')]
    public function test_the_week_view_shows_the_bookings_that_occupy_its_days_in_local_time(): void
    {
        // The built-in list the view falls back to holds only what has not ended yet.
        self::assertSame(['Bis Mitternacht'], self::titles($this->week()));
        self::assertSame(['offered' => [], 'shown' => [], 'rows' => []], $this->week()['absences']);
        $props = $this->week(['list' => 'all']);

        self::assertSame('2026-12-10', $props['date']);
        self::assertSame('2026-12-10', $props['today']);
        self::assertSame(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'], $props['days']);
        self::assertSame(['year' => 2026, 'week' => 50], $props['week']);
        self::assertSame(['previousYear' => '2025-12-10', 'previousMonth' => '2026-11-12', 'previous' => '2026-12-03', 'next' => '2026-12-17', 'nextMonth' => '2027-01-07', 'nextYear' => '2027-12-10'], $props['steps']);
        self::assertFalse($props['moved']);
        // A booking that began before the week and one that ends at midnight after it are in; the
        // next week and the cancelled booking are not.
        self::assertSame(['Lager', 'Rorate', 'Bis Mitternacht'], self::titles($props));
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertSame(3, $result['total']);
        self::assertNull($result['complete']);
        self::assertIsArray($result['bookings']);
        self::assertIsArray($result['bookings'][1]);
        // Zurich is an hour ahead of UTC in December: the stored instant is shown at its wall time.
        self::assertSame(['day' => '2026-12-08', 'minute' => 390, 'at' => (new DateTimeImmutable('2026-12-08 05:30:00 UTC'))->getTimestamp(), 'offset' => null], $result['bookings'][1]['start']);
        self::assertTrue($result['bookings'][1]['mine']);
        self::assertFalse($result['bookings'][0]['mine'] ?? true);
        self::assertSame(['value' => 'all', 'name' => 'All bookings', 'mark' => null], is_array($props['lists']) ? $props['lists'][0] : null);
    }

    #[Requirement('FR-CAL-003')]
    #[Requirement('FR-CAL-007')]
    public function test_cancelled_bookings_are_shown_only_when_the_address_asks(): void
    {
        self::assertSame(['Lager', 'Rorate', 'Abgesagt', 'Bis Mitternacht'], self::titles($this->week(['list' => 'all', 'cancelled' => '1'])));
        self::assertSame(['cancelled' => '1', 'own' => '1'], $this->week(['own' => '1', 'cancelled' => '1'])['state']);
    }

    #[Requirement('FR-CAL-037')]
    #[Requirement('FR-CAL-040')]
    public function test_the_colour_rule_and_the_cancelled_setting_are_shared_state_of_the_address(): void
    {
        $props = $this->week(['list' => 'all', 'colour' => 'status', 'cancelled' => '1']);
        $result = $props['result'];
        self::assertIsArray($result);
        // Every colour rule of lists is offered, and the view names the rule it shows.
        self::assertIsArray($result['colours']);
        $offered = array_column($result['colours'], 'name');
        foreach ($this->app->make(ListDefinitions::class)->colours() as $rule) {
            self::assertContains($rule, $offered);
        }
        self::assertIsArray($result['colour']);
        self::assertSame(['status', __('criteria.attribute.status')], [$result['colour']['attribute'], $result['colour']['label']]);
        self::assertIsArray($result['bookings']);
        $labels = array_map(static fn (mixed $booking): mixed => is_array($booking) && is_array($booking['colour']) ? $booking['colour']['label'] : null, $result['bookings']);
        self::assertContains(__('bookings.status.cancelled'), $labels);
        self::assertSame(['cancelled' => '1', 'colour' => 'status', 'list' => 'all'], $props['state']);
        // The other views read the same state from the same address.
        $this->get(route('calendar.month', ['list' => 'all', 'colour' => 'status', 'cancelled' => '1']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.result.colour.attribute', 'status')
            ->where('toggles.cancelled', true));
        $this->get(route('calendar.day', ['list' => 'all', 'colour' => 'status', 'cancelled' => '1']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('result.colour.attribute', 'status')
            ->where('toggles.cancelled', true));
    }

    #[Requirement('FR-CAL-003')]
    public function test_an_address_with_an_unknown_parameter_or_a_malformed_value_is_refused(): void
    {
        foreach ([['what' => '1'], ['date' => '2026-13-01'], ['list' => 'abc'], ['parish' => '-1'], ['own' => 'yes'], ['days' => 'christmas'], ['groups' => 'x'], ['colour' => 'Not A Rule'], ['colour' => 'no_such_rule']] as $query) {
            $this->get(route('calendar.week', $query))->assertBadRequest();
        }
        $this->get(route('calendar.index', ['date' => '2026-12-24', 'own' => '1']))->assertRedirect(route('calendar.week', ['date' => '2026-12-24', 'own' => '1']));
        $this->get(route('calendar.index', ['nonsense' => '1']))->assertBadRequest();
    }

    #[Requirement('FR-CAL-002')]
    public function test_a_date_outside_the_calendar_is_moved_into_it(): void
    {
        $before = $this->week(['date' => '1999-12-31']);
        self::assertTrue($before['moved']);
        self::assertSame('2000-01-01', $before['date']);
        $after = $this->week(['date' => '2100-01-01']);
        self::assertTrue($after['moved']);
        self::assertSame('2099-12-31', $after['date']);
        // The ISO week of the fourth day belongs to another year than the date.
        self::assertSame(['year' => 2099, 'week' => 53], $this->week(['date' => '2099-12-31'])['week']);
    }

    #[Requirement('FR-CAL-005')]
    #[Requirement('FR-CAL-006')]
    #[Requirement('FR-LST-022')]
    #[Requirement('FR-LST-023')]
    public function test_the_list_falls_back_from_the_address_to_the_agenda_the_main_list_and_the_built_in_list(): void
    {
        $fallback = $this->week()['list'];
        self::assertIsArray($fallback);
        self::assertSame('fallback', $fallback['reason']);

        $list = $this->saved('Rorate');
        $this->post(route('lists.mark', $list), ['main' => true])->assertRedirect();
        self::assertSame(['value' => (string) $list, 'name' => 'Rorate', 'reason' => 'main', 'available' => true, 'shown' => true], $this->week()['list']);
        self::assertSame(['Rorate'], self::titles($this->week()));

        $this->put(route('weekly-agenda.update'), ['choice' => 'all'])->assertRedirect(route('weekly-agenda.edit'));
        self::assertSame(['value' => 'all', 'name' => 'All bookings', 'reason' => 'agenda', 'available' => true, 'shown' => true], $this->week()['list']);

        self::assertSame(['value' => (string) $list, 'name' => 'Rorate', 'reason' => 'chosen', 'available' => true, 'shown' => true], $this->week(['list' => (string) $list])['list']);
        $missing = $this->week(['list' => '999999']);
        self::assertSame(['value' => '999999', 'name' => null, 'reason' => 'chosen', 'available' => false, 'shown' => false], $missing['list']);
        self::assertNull($missing['result']);
    }

    #[Requirement('FR-LST-023')]
    public function test_the_weekly_agenda_is_one_of_all_bookings_the_main_list_or_a_list_the_reader_may_see(): void
    {
        $list = $this->saved('Rorate');
        $this->get(route('weekly-agenda.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/WeeklyAgenda')
            ->where('choice', 'main')
            ->where('list', null)
            ->where('lists', fn ($lists): bool => collect($lists)->contains('value', (string) $list) && ! collect($lists)->contains('value', 'all')));
        $this->put(route('weekly-agenda.update'), ['choice' => 'list', 'list' => $list])->assertRedirect(route('weekly-agenda.edit'));
        $this->get(route('weekly-agenda.edit'))->assertInertia(fn (Assert $page) => $page->where('choice', 'list')->where('list', $list));
        $agenda = $this->week()['list'];
        self::assertIsArray($agenda);
        self::assertSame('agenda', $agenda['reason']);

        foreach ([['choice' => 'list', 'list' => 999999], ['choice' => 'list'], ['choice' => 'other']] as $refused) {
            $this->put(route('weekly-agenda.update'), $refused)->assertSessionHasErrors('list');
        }
    }

    #[Requirement('FR-CAL-009')]
    #[Requirement('FR-CAL-045')]
    #[Requirement('NFR-I18N-011')]
    public function test_the_days_show_the_holidays_of_the_kinds_asked_for(): void
    {
        // Each tenant keeps its own holidays: another tenant's holiday on the same day is not shown here.
        $this->asTenantB(fn (): mixed => $this->app->make(CalendarDays::class)->add(CalendarDayKind::PublicHoliday, '2026-12-08', '2026-12-08', 'Anderswo', null, null, 1));
        $days = $this->app->make(CalendarDays::class);
        $days->add(CalendarDayKind::PublicHoliday, '2026-12-08', '2026-12-08', 'Mariä Empfängnis', null, null, 1);
        $days->add(CalendarDayKind::SchoolHoliday, '2026-12-12', '2027-01-03', 'Weihnachtsferien', null, $this->martin, 1);

        self::assertSame(['2026-12-08' => [['kind' => 'public_holiday', 'label' => 'Mariä Empfängnis', 'token' => 4]], '2026-12-12' => [['kind' => 'school_holiday', 'label' => 'Weihnachtsferien', 'token' => 5]], '2026-12-13' => [['kind' => 'school_holiday', 'label' => 'Weihnachtsferien', 'token' => 5]]], $this->week()['entries']);
        self::assertSame(['2026-12-08' => [['kind' => 'public_holiday', 'label' => 'Mariä Empfängnis', 'token' => 4]]], $this->week(['days' => 'public_holiday'])['entries']);
        self::assertSame([], $this->week(['days' => 'none'])['entries']);
        self::assertSame(['Anderswo'], $this->asTenantB(fn (): array => array_merge(...array_values($this->app->make(CalendarDays::class)->labels(['2026-12-08'], [CalendarDayKind::PublicHoliday], [])))));
        // Each kind in its colour, after the booking kinds' (ADR-0088 item 3).
        self::assertSame(['public_holiday' => 4, 'school_holiday' => 5, 'print_submission_deadline' => 6, 'print_issue_date' => 7, 'print_validity_date' => 8], $this->week()['dayColours']);
    }

    #[Requirement('FR-CAL-061')]
    #[Requirement('FR-PUB-055')]
    public function test_the_print_channel_dates_are_offered_not_shown_by_default_and_name_their_channel(): void
    {
        $channel = $this->app->make(BookingCatalogs::class)->addEntry(CatalogKind::PrintChannel, 'Pfarreiblatt');
        self::assertIsInt($channel);
        $days = $this->app->make(CalendarDays::class);
        $days->add(CalendarDayKind::PrintSubmissionDeadline, '2026-12-09', '2026-12-09', 'Januar', null, null, 1, $channel);
        $days->add(CalendarDayKind::PrintIssueDate, '2026-12-11', '2026-12-11', 'Dezember', null, null, 1, $channel);

        $week = $this->week();
        self::assertSame(['public_holiday', 'school_holiday', 'print_submission_deadline', 'print_issue_date', 'print_validity_date'], $week['dayKinds']);
        self::assertSame([], $week['entries'], 'The print kinds are not shown by default.');
        self::assertSame([
            '2026-12-09' => [['kind' => 'print_submission_deadline', 'label' => 'Pfarreiblatt: Januar', 'token' => 6]],
            '2026-12-11' => [['kind' => 'print_issue_date', 'label' => 'Pfarreiblatt: Dezember', 'token' => 7]],
        ], $this->week(['days' => 'print_submission_deadline,print_issue_date'])['entries']);
        self::assertSame(['2026-12-11' => [['kind' => 'print_issue_date', 'label' => 'Pfarreiblatt: Dezember', 'token' => 7]]], $this->week(['days' => 'print_issue_date'])['entries']);
    }

    #[Requirement('FR-CAL-064')]
    public function test_the_days_on_which_the_clocks_change_name_the_skipped_and_the_repeated_hour(): void
    {
        self::assertSame(['2026-03-29' => ['skipped' => [120, 180]]], $this->week(['date' => '2026-03-29'])['clock']);
        self::assertSame(['2026-10-25' => ['repeated' => [120, 180]]], $this->week(['date' => '2026-10-25'])['clock']);
        self::assertSame([], $this->week()['clock']);
    }

    #[Requirement('FR-CAL-038')]
    #[Requirement('FR-CAL-044')]
    #[Requirement('FR-CAL-046')]
    #[Requirement('FR-CAL-060')]
    public function test_the_absence_layer_shows_the_chosen_staff_groups_once_or_per_group(): void
    {
        $this->app->instance(Absences::class, new class implements Absences
        {
            public function groups(int $account): array
            {
                return [new StaffGroup(1, 'Seelsorge'), new StaffGroup(2, 'Sekretariat')];
            }

            public function groupsOf(int $person): array
            {
                return [1];
            }

            public function during(array $groups, string $first, string $last, int $account): array
            {
                return array_values(array_filter([
                    new AbsenceEntry(7, 1, 3, 'Anna Muster', 'Ferien', '2026-12-01', '2026-12-09'),
                    new AbsenceEntry(7, 2, 3, 'Anna Muster', 'Ferien', '2026-12-01', '2026-12-09'),
                ], static fn (AbsenceEntry $entry): bool => in_array($entry->group, $groups, true)));
            }
        });

        $own = $this->week()['absences'];
        self::assertIsArray($own);
        self::assertSame([1], $own['shown']);
        $both = $this->week(['groups' => '1,2'])['absences'];
        self::assertIsArray($both);
        self::assertIsArray($both['rows']);
        self::assertSame([1, 2], array_column($both['rows'], 'group'));
        self::assertCount(1, $both['rows'][0]['entries']);
        self::assertSame([], $both['rows'][1]['entries']);
        $twice = $this->week(['groups' => '1,2', 'dedupe' => '0'])['absences'];
        self::assertIsArray($twice);
        self::assertIsArray($twice['rows']);
        self::assertCount(1, $twice['rows'][1]['entries']);
        // One filter, part of the address, chooses the groups of every view that shows absences.
        self::assertIsArray($this->week(['groups' => '1,2'])['state']);
        self::assertSame('1,2', $this->week(['groups' => '1,2'])['state']['groups'] ?? null);
        $this->get(route('calendar.year', ['groups' => '1,2', 'date' => '2026-12-07']))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('calendar/Year')
            ->where('absences.shown', [1, 2])
            ->where('state.groups', '1,2')
            ->where('absences.rows.0.entries.0.name', 'Anna Muster')
            ->where('absences.rows.0.entries.0.type', 'Ferien')
            ->where('absences.rows.0.entries.0.first', '2026-12-01')
            ->has('absences.rows.1.entries', 0));
        $none = $this->week(['groups' => 'none'])['absences'];
        self::assertIsArray($none);
        self::assertSame([], $none['rows']);
    }
}
