<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Registration;

use App\Adapters\Http\Administration\ModuleSettingsController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Registration\RegistrationsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\People\Contracts\People;
use App\Modules\Registration\Infrastructure\RegistrationTable;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use IntlDateFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Event registration, switched per tenant (FR-REG-001 to FR-REG-012, ADR-0104). */
#[CoversClass(ModuleSettingsController::class)]
#[CoversClass(BookingsController::class)]
#[CoversClass(RegistrationsController::class)]
#[CoversClass(RegistrationTable::class)]
final class RegistrationTest extends TestCase
{
    use TenantDatabases;

    private int $parish;

    private int $anna;

    private int $beat;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', 'anna@example.ch');
        $this->beat = $this->app->make(People::class)->register('Beat', 'Kontakt', 'beat@example.ch');
    }

    /** @param list<Permission> $permissions */
    private function account(array $permissions, ?int $person = null): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create($person === null ? [] : ['person_id' => $person]);
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    private function editor(): Account
    {
        return $this->account([Permission::CreateBookings, Permission::EditAllBookings]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'kind' => 'event',
            'title' => 'Familienlager',
            'start' => '2027-04-10T09:00',
            'end' => '2027-04-10T17:00',
            'status' => 'planned',
            'organizer' => $this->anna,
            'parishes' => [$this->parish],
            ...$changes,
        ];
    }

    private function last(): int
    {
        $all = $this->app->make(Bookings::class)->all();

        return $all[array_key_last($all)]->id;
    }

    private function switchOn(): void
    {
        $this->app->make(OptionalModules::class)->set(OptionalModules::REGISTRATION, true);
    }

    /** An event with a deadline and Beat as its registration contact. */
    private function event(string $deadline = '2027-03-20T18:00'): int
    {
        $this->switchOn();
        $this->actingAs($this->editor());
        $this->post(route('bookings.store'), $this->form(['registration_deadline' => $deadline, 'registration_person' => $this->beat]))->assertSessionHasNoErrors();

        return $this->last();
    }

    #[Requirement('FR-REG-001')]
    #[Requirement('FR-REG-002')]
    #[Requirement('FR-REG-003')]
    #[Requirement('FR-EVT-023')]
    public function test_an_administrator_switches_the_module_and_events_then_carry_a_deadline_and_a_contact(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor);
        // Off: the form offers no field and a value sent anyway is not stored (FR-REG-001 criterion 1).
        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('registration', false));
        $this->post(route('bookings.store'), $this->form(['title' => 'Ohne Modul', 'registration_deadline' => '2027-03-20T18:00', 'registration_person' => $this->beat]))->assertSessionHasNoErrors();
        $off = $this->last();
        self::assertNull($this->app->make(Bookings::class)->find($off)?->registrationDeadline);
        $this->get(route('bookings.show', $off))->assertInertia(fn (Assert $page) => $page->where('booking.registration', null));
        $this->get(route('registrations.index', $off))->assertNotFound();

        $this->put(route('admin.settings.modules'), ['registration' => '1'])->assertForbidden();
        $this->actingAs($this->account([Permission::AdministerTenant]));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('modules', [['name' => 'registration', 'on' => false]]));
        $this->put(route('admin.settings.modules'), ['registration' => 'maybe'])->assertSessionHasErrors('registration');
        $this->put(route('admin.settings.modules'), ['registration' => '1'])->assertRedirect(route('admin.settings.edit'));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('modules', [['name' => 'registration', 'on' => true]]));
        $audit = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'settings.changed'), 1, 10)->records;
        self::assertSame('modules.registration', $audit[0]->subjectId);

        // On: the fields are offered, stored and shown; a date alone means the end of that day (FR-REG-002 criterion 1).
        $this->actingAs($editor);
        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('registration', true));
        // An event saved while the module was off keeps its meaning: no deadline, no contact (FR-EVT-023 criterion 3).
        $before = $this->app->make(Bookings::class)->find($off);
        self::assertSame([null, null, 'Ohne Modul'], [$before?->registrationDeadline, $before?->registrationPerson, $before?->title]);
        $this->post(route('bookings.store'), $this->form(['registration_deadline' => 'soon']))->assertSessionHasErrors('registration_deadline');
        $this->post(route('bookings.store'), $this->form(['registration_person' => 999_999]))->assertSessionHasErrors('registration_person');
        $this->post(route('bookings.store'), $this->form(['registration_deadline' => '2027-03-20', 'registration_person' => $this->beat]))->assertSessionHasNoErrors();
        $on = $this->last();
        $stored = $this->app->make(Bookings::class)->find($on);
        self::assertSame(['2027-03-20 22:59', $this->beat], [$stored?->registrationDeadline?->format('Y-m-d H:i'), $stored?->registrationPerson]);
        $this->get(route('bookings.show', $on))->assertInertia(fn (Assert $page) => $page
            ->where('booking.registration.deadline', $stored?->registrationDeadline?->getTimestamp())
            ->where('booking.registration.person', 'Beat Kontakt')
            ->where('booking.registration.personId', $this->beat));
        $this->get(route('bookings.edit', $on))->assertInertia(fn (Assert $page) => $page
            ->where('booking.registration_deadline', '2027-03-20T23:59')
            ->where('booking.registration_person', $this->beat));
        // Both fields are optional (FR-REG-002 and FR-REG-003 criterion 2).
        $this->put(route('bookings.update', $on), $this->form())->assertSessionHasNoErrors();
        self::assertNull($this->app->make(Bookings::class)->find($on)?->registrationPerson);
        $this->put(route('bookings.update', $on), $this->form(['registration_deadline' => '2027-03-20T12:00', 'registration_person' => $this->beat]))->assertSessionHasNoErrors();

        // Switching off hides the fields and a save keeps the values; switching on shows them unchanged (FR-REG-001 note).
        $this->app->make(OptionalModules::class)->set(OptionalModules::REGISTRATION, false);
        $this->put(route('bookings.update', $on), $this->form(['title' => 'Familienlager 2027']))->assertSessionHasNoErrors();
        $this->get(route('bookings.show', $on))->assertInertia(fn (Assert $page) => $page->where('booking.registration', null));
        $this->switchOn();
        $kept = $this->app->make(Bookings::class)->find($on);
        self::assertSame(['2027-03-20 11:00', $this->beat], [$kept?->registrationDeadline?->format('Y-m-d H:i'), $kept?->registrationPerson]);
    }

    #[Requirement('FR-REG-002')]
    #[Requirement('FR-REG-005')]
    #[Requirement('FR-REG-006')]
    public function test_lists_select_by_the_deadline_and_the_contact_and_show_them_as_columns_only_with_the_module(): void
    {
        $with = $this->event('2027-03-20T18:00');
        $this->post(route('bookings.store'), $this->form(['title' => 'Ohne Frist']))->assertSessionHasNoErrors();
        $without = $this->last();
        $evaluation = $this->app->make(ListEvaluation::class);
        $definitions = $this->app->make(ListDefinitions::class);
        $select = static fn (string $attribute, Operator $operator, array $values = []): ListDefinition => new ListDefinition([BookingKind::Event], [new ListCriterion($attribute, $operator, $values)]);

        self::assertSame([$with], $evaluation->page($select('registration_deadline', Operator::On, ['2027-03-20']), 0, 10));
        self::assertSame([], $evaluation->page($select('registration_deadline', Operator::Before, ['2027-03-20']), 0, 10));
        self::assertSame([$with], $evaluation->page($select('registration_deadline', Operator::Between, ['2027-03-01', '2027-03-31']), 0, 10));
        self::assertSame([$without], $evaluation->page($select('registration_deadline', Operator::IsEmpty), 0, 10));
        self::assertSame([$with], $evaluation->page($select('registration_deadline', Operator::IsNotEmpty), 0, 10));
        self::assertSame([$with], $evaluation->page($select('registration_person', Operator::IsOneOf, [$this->beat]), 0, 10));
        self::assertArrayHasKey('registration_deadline', $definitions->columns());
        self::assertArrayHasKey('registration_person', $definitions->columns());
        self::assertSame([], $definitions->problemsOfSaving($select('registration_deadline', Operator::IsNotEmpty)));

        // Off: neither the criterion nor the column exists (FR-REG-005 and FR-REG-006 criterion 3).
        $this->app->make(OptionalModules::class)->set(OptionalModules::REGISTRATION, false);
        self::assertArrayNotHasKey('registration_deadline', $definitions->columns());
        self::assertArrayNotHasKey('registration_person', $definitions->columns());
        self::assertNotSame([], $definitions->problemsOfSaving($select('registration_deadline', Operator::IsNotEmpty)));
    }

    #[Requirement('FR-REG-007')]
    #[Requirement('FR-REG-008')]
    #[Requirement('FR-REG-011')]
    public function test_the_office_records_requests_that_are_listed_oldest_first_with_a_count_per_status(): void
    {
        $booking = $this->event();
        $this->get(route('registrations.index', $booking))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('bookings/Registrations')
            ->where('entries', [])
            ->where('counts', ['requested' => 0, 'confirmed' => 0, 'cancelled' => 0, 'waitlisted' => 0])
            ->where('mayRecord', true));
        $this->post(route('registrations.store', $booking), ['contact_name' => ' '])->assertSessionHasErrors(['contact_name' => __('registrations.problem.name_required')]);
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Carla', 'contact_email' => 'not an address'])->assertSessionHasErrors(['contact_email' => __('registrations.problem.invalid_email')]);
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Carla', 'person' => 999_999])->assertSessionHasErrors('person');
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Carla Gast', 'contact_email' => 'carla@example.ch', 'contact_phone' => '044 000 00 00'])
            ->assertSessionHasNoErrors()->assertRedirect(route('registrations.index', $booking));
        $this->clock->advance(new DateInterval('PT1M'));
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Anna Muster', 'person' => $this->anna])->assertSessionHasNoErrors();

        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.name', 'Carla Gast')
            ->where('entries.0.status', 'requested')
            ->where('entries.0.recordedAt', (new DateTimeImmutable('2027-03-01 08:00:00 UTC'))->getTimestamp())
            ->where('entries.1.name', 'Anna Muster')
            ->where('entries.1.person', 'Anna Muster')
            ->where('counts.requested', 2));

        $entry = DB::table('registration_entries')->where('contact_name', 'Carla Gast')->value('id');
        self::assertIsNumeric($entry);
        $this->put(route('registrations.status', (int) $entry), ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->put(route('registrations.status', (int) $entry), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.status', 'confirmed')
            ->where('counts', ['requested' => 1, 'confirmed' => 1, 'cancelled' => 0, 'waitlisted' => 0]));
        // The change of status is recorded with the account and the time (FR-REG-008 criterion 3), without contact data.
        $changed = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'registration.status_changed'), 1, 10)->records;
        self::assertSame([['status' => 'confirmed']], array_map(static fn ($record): ?array => $record->after, $changed));
        self::assertSame(['2027-03-01 08:01:00', 'confirmed'], [DB::table('registration_entries')->where('id', $entry)->value('status_changed_at'), DB::table('registration_entries')->where('id', $entry)->value('status')]);
        // No other status can be stored (FR-REG-008 criterion 2).
        $this->expectException(QueryException::class);
        DB::table('registration_entries')->where('id', $entry)->update(['status' => 'paid']);
    }

    #[Requirement('FR-REG-010')]
    public function test_a_request_after_the_deadline_is_refused_with_the_deadline_unless_the_account_may_edit_the_booking(): void
    {
        $booking = $this->event('2027-03-01T09:05');
        $contact = $this->account([], $this->beat);
        $this->actingAs($contact);
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Früh'])->assertSessionHasNoErrors();

        $this->clock->advance(new DateInterval('PT10M'));
        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page->where('mayRecord', false));
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Spät'])
            ->assertSessionHasErrors(['registration' => __('registrations.problem.deadline_passed', ['deadline' => (new IntlDateFormatter('en', IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, 'Europe/Zurich'))->format(new DateTimeImmutable('2027-03-01 08:05:00 UTC'))])]);
        self::assertSame(['Früh'], DB::table('registration_entries')->pluck('contact_name')->all());

        $this->actingAs($this->editor());
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Nachgemeldet'])->assertSessionHasNoErrors();
        self::assertSame(2, DB::table('registration_entries')->count());
    }

    #[Requirement('FR-REG-012')]
    public function test_contact_details_of_requests_reach_only_holders_of_contact_data_and_the_registration_contact(): void
    {
        $booking = $this->event();
        $this->post(route('registrations.store', $booking), ['contact_name' => 'Carla Gast', 'contact_email' => 'carla@example.ch', 'contact_phone' => '044 000 00 00'])->assertSessionHasNoErrors();

        // An editor without the permission reads the name and the status, not the details (criterion 1).
        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page
            ->where('readsContacts', false)
            ->where('entries.0.name', 'Carla Gast')
            ->where('entries.0.email', null)
            ->where('entries.0.phone', null));
        $this->actingAs($this->account([Permission::ViewContactData]));
        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page
            ->where('readsContacts', true)
            ->where('mayRecord', false)
            ->where('entries.0.email', 'carla@example.ch'));
        $this->post(route('registrations.store', $booking), ['contact_name' => 'X'])->assertForbidden();

        // The registration contact reads and records the requests of the booking (criterion 2).
        $this->actingAs($this->account([], $this->beat));
        $this->get(route('registrations.index', $booking))->assertInertia(fn (Assert $page) => $page
            ->where('readsContacts', true)
            ->where('mayRecord', true)
            ->where('entries.0.phone', '044 000 00 00'));
        $entry = DB::table('registration_entries')->value('id');
        self::assertIsNumeric($entry);
        $this->put(route('registrations.status', (int) $entry), ['status' => 'waitlisted'])->assertSessionHasNoErrors();
        $this->actingAs($this->account([], $this->anna));
        $this->put(route('registrations.status', (int) $entry), ['status' => 'cancelled'])->assertForbidden();

        // Requests never appear in public output (criterion 3): nothing that serves it reads them.
        $public = [...glob(base_path('app/Adapters/Interfaces/*/*.php')) ?: [], ...glob(base_path('app/Platform/Publication/*.php')) ?: []];
        self::assertNotSame([], $public);
        foreach ($public as $file) {
            $code = (string) file_get_contents($file);
            self::assertStringNotContainsString('registration_entries', $code, $file);
            self::assertStringNotContainsString('Registration\\Contracts', $code, $file);
        }
    }
}
