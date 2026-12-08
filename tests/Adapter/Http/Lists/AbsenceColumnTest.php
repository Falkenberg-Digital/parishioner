<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Absences\AbsentPersons;
use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Lists\ListCells;
use App\Adapters\Http\Lists\ListResults;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\Evaluation;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\SetupKind;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\ResultCells;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The absence column, its criterion and the warning on saving, each as the reader may know it
 * (ADR-0095).
 */
#[CoversClass(AbsentPersons::class)]
#[CoversClass(ListCells::class)]
#[CoversClass(ListResults::class)]
#[CoversClass(Evaluation::class)]
#[CoversClass(DefinitionCompiler::class)]
#[CoversClass(BookingsController::class)]
final class AbsenceColumnTest extends TestCase
{
    use ResultCells;
    use TenantDatabases;

    private Authenticatable $keeperAccount;

    private Authenticatable $otherAccount;

    private int $keeper;

    private int $other;

    private int $anna;

    private int $beat;

    private int $parish;

    private string $holiday;

    protected function setUp(): void
    {
        parent::setUp();
        // It is 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $people = $this->app->make(People::class);
        $this->anna = $people->register('Anna', 'Muster', null);
        $this->beat = $people->register('Beat', 'Beispiel', null);
        $permissions = $this->app->make(Permissions::class);
        $this->keeperAccount = AccountFactory::new()->withTwoFactor()->create();
        $this->otherAccount = AccountFactory::new()->withTwoFactor()->create();
        [$this->keeper, $this->other] = [self::id($this->keeperAccount), self::id($this->otherAccount)];
        foreach ([$this->keeper, $this->other] as $account) {
            $permissions->replace($account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        }
        $setup = $this->app->make(AbsenceSetup::class);
        $group = $setup->entries(SetupKind::StaffGroup)[0]->id;
        $type = $setup->entries(SetupKind::AbsenceType)[0]->id;
        $setup->setMembers($group, [$this->anna, $this->beat], $this->keeper);
        $setup->setKeepers($group, [$this->keeper], $this->keeper);
        $book = $this->app->make(AbsenceBook::class);
        $absence = $book->record(new AbsenceDraft($this->anna, $group, $type, [['2026-12-20', '2026-12-21']]), $this->keeper);
        self::assertIsInt($absence);
        $this->holiday = (string) $book->find($absence, $this->keeper)?->typeLabel;

        $this->actingAs($this->keeperAccount);
        $event = ['kind' => 'event', 'status' => 'planned', 'parishes' => [$parish], 'organizer' => $this->beat];
        foreach ([
            // Anna contributes on a day of her absence; the second booking ends at midnight before it.
            [...$event, 'title' => 'Adventskonzert', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'contributors' => [$this->anna]],
            [...$event, 'title' => 'Vorabend', 'start' => '2026-12-19T22:00', 'end' => '2026-12-20T00:00', 'contributors' => [$this->anna]],
            [...$event, 'title' => 'Vesper', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function found(Authenticatable $account, array $query): array
    {
        $this->actingAs($account);
        $result = [];
        $this->get(route('search.advanced', $query))->assertOk()->assertInertia(function (Assert $page) use (&$result): void {
            $result = $page->toArray()['props']['result'];
        });
        self::assertIsArray($result);

        /** @var array<string, mixed> $result */
        return $result;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return list<string>
     */
    private static function titles(array $result): array
    {
        self::assertIsArray($result['bookings']);

        return array_values(array_map(static fn (mixed $booking): string => is_array($booking) && is_string($booking['title'] ?? null) ? $booking['title'] : '', $result['bookings']));
    }

    #[Requirement('FR-ABS-015')]
    #[Requirement('FR-ABS-016')]
    #[Requirement('FR-ABS-024')]
    public function test_the_column_names_the_absent_person_and_the_type_only_for_a_reader_who_may_read_the_absence(): void
    {
        $query = ['c' => [['a' => 'title', 'o' => 'is_not_empty']], 'cols' => 'title,assigned_person_absent', 'sort' => 'start'];
        $kept = $this->found($this->keeperAccount, $query);
        $name = (string) $this->app->make(People::class)->displayName($this->anna);

        self::assertSame(['Vorabend', 'Adventskonzert', 'Vesper'], self::titles($kept));
        self::assertSame(['', "{$name} ({$this->holiday})", ''], self::column($kept, 'assigned_person_absent'));
        self::assertIsArray($kept['columns']);
        self::assertSame([false, false], [$kept['columns'][1]['sortable'], $kept['columns'][1]['counted']]);
        self::assertIsArray($kept['bookings']);
        self::assertSame([['id' => $this->anna, 'name' => $name, 'note' => $this->holiday]], $kept['bookings'][1]['cells'][1]['people']);
        // Another account reads no absence of the group.
        self::assertSame(['', '', ''], self::column($this->found($this->otherAccount, $query), 'assigned_person_absent'));
        // Withdrawn, the absence no longer counts (FR-ABS-020 criterion 4).
        DB::table('absence_ranges')->delete();
        DB::table('absences')->delete();
        self::assertSame(['', '', ''], self::column($this->found($this->keeperAccount, $query), 'assigned_person_absent'));
    }

    #[Requirement('FR-ABS-015')]
    #[Requirement('FR-SRC-023')]
    public function test_the_criterion_finds_the_bookings_of_an_absent_person_as_the_reader_may_read_them(): void
    {
        $absent = ['c' => [['a' => 'assigned_person_absent', 'o' => 'is_true']], 'sort' => 'start'];
        $present = ['c' => [['a' => 'assigned_person_absent', 'o' => 'is_false']], 'sort' => 'start'];

        self::assertSame(['Adventskonzert'], self::titles($this->found($this->keeperAccount, $absent)));
        self::assertSame(['Vorabend', 'Vesper'], self::titles($this->found($this->keeperAccount, $present)));
        self::assertSame([], self::titles($this->found($this->otherAccount, $absent)));
        self::assertSame(['Vorabend', 'Adventskonzert', 'Vesper'], self::titles($this->found($this->otherAccount, $present)));
    }

    #[Requirement('FR-ABS-028')]
    public function test_saving_a_booking_that_assigns_an_absent_person_warns_and_saves(): void
    {
        $name = (string) $this->app->make(People::class)->displayName($this->anna);
        $form = ['kind' => 'event', 'status' => 'planned', 'parishes' => [$this->parish], 'organizer' => $this->anna, 'title' => 'Rorate', 'start' => '2026-12-21T06:00', 'end' => '2026-12-21T07:00'];

        $this->actingAs($this->keeperAccount);
        $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', __('bookings.saved_with_absent', ['persons' => "{$name} ({$this->holiday})"]));
        self::assertTrue(DB::table('bookings')->where('title', 'Rorate')->exists());

        // Another account saves without a warning, since it may not read the absence.
        $this->actingAs($this->otherAccount);
        $this->post(route('bookings.store'), [...$form, 'title' => 'Laudes'])->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success')
            ->assertInertiaFlash('toast.message', __('bookings.created'));
        // Changing it later warns too, and the change stands.
        $this->actingAs($this->keeperAccount);
        $rorate = DB::table('bookings')->where('title', 'Rorate')->value('id');
        $this->put(route('bookings.update', $rorate), [...$form, 'title' => 'Rorate am Morgen'])->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning');
        self::assertTrue(DB::table('bookings')->where('title', 'Rorate am Morgen')->exists());
    }

    private static function id(Authenticatable $account): int
    {
        $id = $account->getAuthIdentifier();
        self::assertIsInt($id);

        return $id;
    }
}
