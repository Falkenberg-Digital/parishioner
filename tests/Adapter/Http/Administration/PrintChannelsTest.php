<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\CatalogForms;
use App\Adapters\Http\Administration\PrintChannelsController;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the print channels: the channels, their columns and their dates (FR-ADM-026, ADR-0098 items 1, 4, 5 and 7). */
#[CoversClass(PrintChannelsController::class)]
#[CoversClass(CatalogForms::class)]
final class PrintChannelsTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @return list<CatalogEntry> */
    private function channels(): array
    {
        return $this->app->make(BookingCatalogs::class)->entries(CatalogKind::PrintChannel);
    }

    /** @return list<CalendarDay> */
    private function dates(): array
    {
        return $this->app->make(CalendarDays::class)->all();
    }

    private function added(string $name): int
    {
        $this->post(route('admin.print-channels.store'), ['name' => $name])->assertSessionHasNoErrors();

        return $this->channels()[array_key_last($this->channels())]->id;
    }

    #[Requirement('FR-ADM-026')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_print_channels(): void
    {
        $this->get(route('admin.print-channels.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::ManageNews), new Grant(Permission::CreateBookings)], 'editor'));
        $this->get(route('admin.print-channels.index'))->assertForbidden();
        $this->post(route('admin.print-channels.store'), ['name' => 'Pfarreiblatt'])->assertForbidden();
        self::assertSame([], $this->channels());

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $channel = $this->added('Pfarreiblatt');

        $this->actingAs($this->account([new Grant(Permission::ManageNews)], 'second'));
        $this->patch(route('admin.print-channels.update', $channel), ['name' => 'Kirchenblatt'])->assertForbidden();
        $this->put(route('admin.print-channels.activate', $channel), ['active' => false])->assertForbidden();
        $this->post(route('admin.print-channels.move', $channel), ['step' => 1])->assertForbidden();
        $this->put(route('admin.print-channels.columns', $channel), ['columns' => ['title']])->assertForbidden();
        $this->post(route('admin.print-channels.dates.store', $channel), ['kind' => 'print_issue_date', 'from' => '2027-03-05', 'label' => 'März'])->assertForbidden();
        self::assertSame([[], 'Pfarreiblatt'], [$this->dates(), $this->channels()[0]->name]);
    }

    #[Requirement('FR-ADM-026')]
    #[Requirement('FR-PUB-052')]
    public function test_an_administrator_adds_renames_moves_and_deactivates_channels(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.print-channels.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/PrintChannels')
            ->where('channels', [])
            ->where('kinds', ['print_submission_deadline', 'print_issue_date', 'print_validity_date'])
            ->where('limits', ['name' => 100, 'label' => 100, 'days' => 100])
            ->has('columnChoices'));

        $this->post(route('admin.print-channels.store'), ['name' => 'Pfarreiblatt'])
            ->assertRedirect(route('admin.print-channels.index'))->assertInertiaFlash('toast.message', __('catalogs.added'));
        $letter = $this->added('Wochenbrief');
        $bulletin = $this->channels()[0]->id;
        $this->post(route('admin.print-channels.store'), ['name' => 'Wochenbrief'])->assertSessionHasErrors(['name' => __('catalogs.problem.name_taken')]);

        $this->patch(route('admin.print-channels.update', $bulletin), ['name' => 'Kirchenblatt'])->assertInertiaFlash('toast.message', __('catalogs.saved'));
        $this->post(route('admin.print-channels.move', $letter), ['step' => -1])->assertRedirect(route('admin.print-channels.index'));
        $this->put(route('admin.print-channels.activate', $bulletin), ['active' => false])->assertRedirect(route('admin.print-channels.index'));

        $this->get(route('admin.print-channels.index'))->assertInertia(fn (Assert $page) => $page
            ->has('channels', 2)
            ->where('channels.0.id', $letter)
            ->where('channels.0.active', true)
            ->where('channels.0.columns', null)
            ->where('channels.0.dates', [])
            ->where('channels.1.name', 'Kirchenblatt')
            ->where('channels.1.active', false));
        self::assertSame(1, DB::table('audit_records')->where('action', 'catalogs.print_channel-deactivated')->count());

        $this->patch(route('admin.print-channels.update', 9999), ['name' => 'Taufen'])->assertNotFound();
        $this->put(route('admin.print-channels.activate', 9999), ['active' => false])->assertNotFound();
        $this->post(route('admin.print-channels.move', 9999), ['step' => 1])->assertNotFound();
        $this->put(route('admin.print-channels.columns', 9999), ['columns' => ['title']])->assertNotFound();
    }

    #[Requirement('FR-PUB-053')]
    public function test_a_channel_keeps_a_column_set_of_its_own_or_none(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $channel = $this->added('Pfarreiblatt');

        $this->put(route('admin.print-channels.columns', $channel), ['columns' => ['start', 'title', 'rooms']])
            ->assertRedirect(route('admin.print-channels.index'))->assertInertiaFlash('toast.message', __('catalogs.saved'));
        self::assertSame(['start', 'title', 'rooms'], $this->app->make(PrintChannelColumns::class)->of($channel));
        $this->get(route('admin.print-channels.index'))->assertInertia(fn (Assert $page) => $page->where('channels.0.columns', ['start', 'title', 'rooms']));

        $this->put(route('admin.print-channels.columns', $channel), ['columns' => ['title', 'title']])
            ->assertSessionHasErrors(['columns' => __('admin.print_channels.columns_invalid')]);
        $this->put(route('admin.print-channels.columns', $channel), ['columns' => ['no_such_attribute']])->assertSessionHasErrors('columns');
        $this->put(route('admin.print-channels.columns', $channel), ['columns' => 'title'])->assertSessionHasErrors('columns');
        self::assertSame(['start', 'title', 'rooms'], $this->app->make(PrintChannelColumns::class)->of($channel));

        $this->put(route('admin.print-channels.columns', $channel), [])->assertSessionHasNoErrors();
        self::assertNull($this->app->make(PrintChannelColumns::class)->of($channel));
        self::assertSame(2, DB::table('audit_records')->where('action', 'print_channels.columns-changed')->count());
    }

    #[Requirement('FR-PUB-055')]
    #[Requirement('FR-CAL-061')]
    public function test_an_administrator_adds_changes_and_removes_the_dates_of_a_channel(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $bulletin = $this->added('Pfarreiblatt');
        $letter = $this->added('Wochenbrief');

        $this->post(route('admin.print-channels.dates.store', $bulletin), ['kind' => 'print_submission_deadline', 'from' => '2027-02-19', 'until' => '', 'label' => 'März', 'colour' => '#00AA00'])
            ->assertRedirect(route('admin.print-channels.index'))
            ->assertInertiaFlash('toast.message', trans_choice('admin.print_channels.dates_added', 1, ['count' => 1]));
        $this->post(route('admin.print-channels.dates.store', $bulletin), ['kind' => 'print_validity_date', 'from' => '2027-03-01', 'until' => '2027-03-03', 'label' => 'März'])
            ->assertInertiaFlash('toast.message', trans_choice('admin.print_channels.dates_added', 3, ['count' => 3]));
        $this->post(route('admin.print-channels.dates.store', $letter), ['kind' => 'print_issue_date', 'from' => '2027-02-19', 'label' => 'Woche 8'])->assertSessionHasNoErrors();

        $deadline = array_values(array_filter($this->dates(), static fn (CalendarDay $day): bool => $day->kind === CalendarDayKind::PrintSubmissionDeadline))[0];
        self::assertSame([CalendarDayKind::PrintSubmissionDeadline, $bulletin, null, '#00aa00'], [$deadline->kind, $deadline->printChannel, $deadline->parish, $deadline->colour]);
        $this->get(route('admin.print-channels.index'))->assertInertia(fn (Assert $page) => $page
            ->has('channels.0.dates', 4)
            ->where('channels.0.dates.0', ['id' => $deadline->id, 'kind' => 'print_submission_deadline', 'day' => '2027-02-19', 'label' => 'März', 'colour' => '#00aa00'])
            ->has('channels.1.dates', 1));

        // The dates of a channel are not holidays, and the holiday page does not reach them.
        $this->get(route('admin.holidays.index'))->assertInertia(fn (Assert $page) => $page->where('holidays', []));
        $this->patch(route('admin.holidays.update', $deadline->id), ['label' => 'Feiertag'])->assertNotFound();
        $this->delete(route('admin.holidays.destroy', $deadline->id))->assertNotFound();
        $this->post(route('admin.holidays.store'), ['kind' => 'print_issue_date', 'from' => '2027-03-05', 'label' => 'März'])
            ->assertSessionHasErrors(['kind' => __('admin.holidays.problem.invalid_kind')]);

        $this->patch(route('admin.print-channels.dates.update', [$bulletin, $deadline->id]), ['label' => 'Ausgabe März', 'colour' => ''])
            ->assertInertiaFlash('toast.message', __('catalogs.saved'));
        $changed = array_values(array_filter($this->dates(), static fn (CalendarDay $day): bool => $day->id === $deadline->id))[0];
        self::assertSame(['Ausgabe März', null], [$changed->label, $changed->colour]);
        // A date of another channel is not found under this one.
        $this->patch(route('admin.print-channels.dates.update', [$letter, $deadline->id]), ['label' => 'Fremd'])->assertNotFound();
        $this->delete(route('admin.print-channels.dates.destroy', [$letter, $deadline->id]))->assertNotFound();

        $this->delete(route('admin.print-channels.dates.destroy', [$bulletin, $deadline->id]))
            ->assertInertiaFlash('toast.message', __('admin.print_channels.date_removed'));
        self::assertCount(4, $this->dates());
        self::assertSame(
            [1, 1, 3 + 1 + 1],
            [
                DB::table('audit_records')->where('action', 'print_dates.changed')->count(),
                DB::table('audit_records')->where('action', 'print_dates.removed')->count(),
                DB::table('audit_records')->where('action', 'print_dates.added')->count(),
            ],
        );
    }

    #[Requirement('FR-PUB-055')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_date_names_its_field(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $channel = $this->added('Pfarreiblatt');
        $valid = ['kind' => 'print_issue_date', 'from' => '2027-03-05', 'label' => 'März'];

        $this->post(route('admin.print-channels.dates.store', $channel), ['kind' => 'public_holiday'] + $valid)->assertSessionHasErrors('kind');
        $this->post(route('admin.print-channels.dates.store', $channel), ['from' => '5.3.2027'] + $valid)->assertSessionHasErrors(['from' => __('admin.holidays.problem.invalid_date')]);
        $this->post(route('admin.print-channels.dates.store', $channel), ['until' => '2027-12-31'] + $valid)->assertSessionHasErrors(['until' => __('admin.holidays.problem.too_many_days')]);
        $this->post(route('admin.print-channels.dates.store', $channel), ['label' => ' '] + $valid)->assertSessionHasErrors('label');
        $this->post(route('admin.print-channels.dates.store', $channel), ['colour' => 'red'] + $valid)->assertSessionHasErrors(['colour' => __('admin.holidays.problem.invalid_colour')]);
        $this->post(route('admin.print-channels.dates.store', 9999), $valid)->assertNotFound();
        $this->patch(route('admin.print-channels.dates.update', [$channel, 9999]), ['label' => 'März'])->assertNotFound();
        self::assertSame([], $this->dates());
    }
}
