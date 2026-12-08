<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\HolidaysController;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of public holidays and school holidays (FR-ADM-025, ADR-0067 item 2). */
#[CoversClass(HolidaysController::class)]
final class HolidaysTest extends TestCase
{
    use TenantDatabases;

    private int $martin;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @return list<CalendarDay> */
    private function days(): array
    {
        return $this->app->make(CalendarDays::class)->all();
    }

    #[Requirement('FR-ADM-025')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_holidays(): void
    {
        $this->get(route('admin.holidays.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.holidays.index'))->assertForbidden();
        $this->post(route('admin.holidays.store'), ['kind' => 'public_holiday', 'from' => '2027-03-26', 'label' => 'Karfreitag'])->assertForbidden();
        self::assertSame([], $this->days());

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.holidays.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Holidays')
            ->where('holidays', [])
            ->where('parishes', [['id' => $this->martin, 'name' => 'St. Martin']])
            ->where('kinds', ['public_holiday', 'school_holiday'])
            ->where('limits', ['label' => 100, 'days' => 100]));
    }

    #[Requirement('FR-ADM-025')]
    #[Requirement('NFR-I18N-011')]
    public function test_an_administrator_adds_a_day_or_a_span_changes_and_removes_a_holiday(): void
    {
        $admin = $this->account([new Grant(Permission::AdministerTenant)]);
        $this->actingAs($admin);

        $this->post(route('admin.holidays.store'), ['kind' => 'public_holiday', 'from' => '2027-03-26', 'until' => '', 'label' => 'Karfreitag', 'colour' => '#AA0000', 'parish' => ''])
            ->assertRedirect(route('admin.holidays.index'))->assertInertiaFlash('toast.message', trans_choice('admin.holidays.added', 1, ['count' => 1]));
        $this->post(route('admin.holidays.store'), ['kind' => 'school_holiday', 'from' => '2027-04-05', 'until' => '2027-04-07', 'label' => 'Frühlingsferien', 'parish' => $this->martin])
            ->assertInertiaFlash('toast.message', trans_choice('admin.holidays.added', 3, ['count' => 3]));

        $friday = $this->days()[0];
        $this->get(route('admin.holidays.index'))->assertInertia(fn (Assert $page) => $page
            ->has('holidays', 4)
            ->where('holidays.0', ['id' => $friday->id, 'kind' => 'public_holiday', 'day' => '2027-03-26', 'label' => 'Karfreitag', 'colour' => '#aa0000', 'parish' => null, 'parishName' => null])
            ->where('holidays.1.day', '2027-04-05')
            ->where('holidays.1.parish', $this->martin)
            ->where('holidays.1.parishName', 'St. Martin'));

        $this->patch(route('admin.holidays.update', $friday->id), ['label' => 'Stiller Freitag', 'colour' => '', 'parish' => $this->martin])
            ->assertRedirect(route('admin.holidays.index'))->assertInertiaFlash('toast.message', __('admin.holidays.saved'));
        $changed = $this->days()[0];
        self::assertSame(['Stiller Freitag', null, $this->martin], [$changed->label, $changed->colour, $changed->parish]);

        $this->delete(route('admin.holidays.destroy', $friday->id))->assertRedirect(route('admin.holidays.index'))->assertInertiaFlash('toast.message', __('admin.holidays.removed'));
        self::assertCount(3, $this->days());
    }

    #[Requirement('FR-ADM-025')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_its_field_and_an_unknown_holiday_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $valid = ['kind' => 'public_holiday', 'from' => '2027-03-26', 'label' => 'Karfreitag'];

        $this->post(route('admin.holidays.store'), ['kind' => 'birthday'] + $valid)->assertSessionHasErrors('kind');
        $this->post(route('admin.holidays.store'), ['kind' => 'print_issue_date'] + $valid)->assertSessionHasErrors(['kind' => __('admin.holidays.problem.invalid_kind')]);
        $this->post(route('admin.holidays.store'), ['from' => '26.3.2027'] + $valid)->assertSessionHasErrors(['from' => __('admin.holidays.problem.invalid_date')]);
        $this->post(route('admin.holidays.store'), ['until' => '2027-03-25'] + $valid)->assertSessionHasErrors(['until' => __('admin.holidays.problem.end_before_start')]);
        $this->post(route('admin.holidays.store'), ['until' => '2027-12-31'] + $valid)->assertSessionHasErrors(['until' => __('admin.holidays.problem.too_many_days')]);
        $this->post(route('admin.holidays.store'), ['label' => str_repeat('a', 101)] + $valid)->assertSessionHasErrors(['label' => __('admin.holidays.problem.invalid_label')]);
        $this->post(route('admin.holidays.store'), ['colour' => 'red'] + $valid)->assertSessionHasErrors(['colour' => __('admin.holidays.problem.invalid_colour')]);
        $this->post(route('admin.holidays.store'), ['parish' => 9999] + $valid)->assertSessionHasErrors(['parish' => __('admin.holidays.problem.unknown_parish')]);
        self::assertSame([], $this->days());

        $this->patch(route('admin.holidays.update', 9999), ['label' => 'Karfreitag'])->assertNotFound();
        $this->delete(route('admin.holidays.destroy', 9999))->assertNotFound();
    }
}
