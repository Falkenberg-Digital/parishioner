<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\ColoursController;
use App\Adapters\Http\Calendar\CalendarContent;
use App\Adapters\Http\Lists\ColourSettings;
use App\Adapters\Http\Lists\ListColours;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\ColourAssignments;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the value colours (FR-CAL-011, ADR-0088 items 3 and 5). */
#[CoversClass(ColoursController::class)]
#[CoversClass(ColourSettings::class)]
#[CoversClass(ListColours::class)]
#[CoversClass(CalendarContent::class)]
final class ColoursTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @return array<int|string, int> */
    private function assigned(string $attribute): array
    {
        return $this->app->make(ColourAssignments::class)->of($attribute);
    }

    #[Requirement('FR-CAL-011')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_changes_colours(): void
    {
        $this->get(route('admin.colours.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.colours.index'))->assertForbidden();
        $this->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['event' => 4]])->assertForbidden();
        self::assertSame([], $this->assigned('booking_kind'));

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.colours.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Colours')
            ->where('attribute', 'booking_kind')
            ->where('tokens', 8)
            ->where('attributes.0', ['name' => 'booking_kind', 'label' => __('criteria.attribute.booking_kind')])
            ->where('attributes.1', ['name' => 'calendar_day', 'label' => __('admin.colours.calendar_day')])
            ->where('attributes', fn ($attributes): bool => ! in_array('duration', collect($attributes)->pluck('name')->all(), true)
                && in_array('status', collect($attributes)->pluck('name')->all(), true)
                && in_array('occurrence_position', collect($attributes)->pluck('name')->all(), true))
            ->where('values', [
                ['value' => 'event', 'label' => __('bookings.kind.event'), 'token' => 1, 'assigned' => null],
                ['value' => 'rental', 'label' => __('bookings.kind.rental'), 'token' => 2, 'assigned' => null],
                ['value' => 'blocked_period', 'label' => __('bookings.kind.blocked_period'), 'token' => 3, 'assigned' => null],
            ]));
        // By default the calendar days take the colours after the booking kinds.
        $this->get(route('admin.colours.index', ['attribute' => 'calendar_day']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('values', [
                ['value' => 'public_holiday', 'label' => __('calendar.day.public_holiday'), 'token' => 4, 'assigned' => null],
                ['value' => 'school_holiday', 'label' => __('calendar.day.school_holiday'), 'token' => 5, 'assigned' => null],
                ['value' => 'print_submission_deadline', 'label' => __('calendar.day.print_submission_deadline'), 'token' => 6, 'assigned' => null],
                ['value' => 'print_issue_date', 'label' => __('calendar.day.print_issue_date'), 'token' => 7, 'assigned' => null],
                ['value' => 'print_validity_date', 'label' => __('calendar.day.print_validity_date'), 'token' => 8, 'assigned' => null],
            ]));
        $this->get(route('admin.colours.index', ['attribute' => 'duration']))->assertNotFound();
        $this->put(route('admin.colours.update'), ['attribute' => 'title', 'tokens' => []])->assertNotFound();
    }

    #[Requirement('FR-CAL-011')]
    #[Requirement('FR-CAL-008')]
    #[Requirement('FR-CAL-009')]
    public function test_an_administrator_assigns_colours_and_a_choice_that_makes_two_values_alike_is_refused(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $back = route('admin.colours.index', ['attribute' => 'booking_kind']);

        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['event' => '4', 'rental' => '0', 'blocked_period' => '0']])
            ->assertRedirect($back)->assertInertiaFlash('toast.message', __('admin.colours.saved'));
        self::assertSame(['event' => 4], $this->assigned('booking_kind'));
        // The automatic kinds and calendar days move to the colours still free.
        $this->get($back)->assertInertia(fn (Assert $page) => $page->where('values.1.token', 1)->where('values.2.token', 2));
        self::assertSame(['public_holiday' => 3, 'school_holiday' => 5, 'print_submission_deadline' => 6, 'print_issue_date' => 7, 'print_validity_date' => 8], $this->app->make(CalendarContent::class)->dayColours());

        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['event' => '2', 'rental' => '2']])
            ->assertRedirect($back)->assertSessionHasErrors(['tokens' => __('admin.colours.problem.same_colour')]);
        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['event' => '9']])
            ->assertSessionHasErrors(['tokens' => __('admin.colours.problem.unknown')]);
        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['meeting' => '1']])
            ->assertSessionHasErrors(['tokens' => __('admin.colours.problem.unknown')]);
        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'calendar_day', 'tokens' => ['public_holiday' => '4']])
            ->assertSessionHasErrors(['tokens' => __('admin.colours.problem.booking_kind')]);
        self::assertSame(['event' => 4], $this->assigned('booking_kind'));

        $this->put(route('admin.colours.update'), ['attribute' => 'calendar_day', 'tokens' => ['public_holiday' => '7']])->assertSessionHasNoErrors();
        $this->from($back)->put(route('admin.colours.update'), ['attribute' => 'booking_kind', 'tokens' => ['rental' => '7']])
            ->assertSessionHasErrors(['tokens' => __('admin.colours.problem.calendar_day')]);
        self::assertSame(['public_holiday' => 7, 'school_holiday' => 3, 'print_submission_deadline' => 5, 'print_issue_date' => 6, 'print_validity_date' => 8], $this->app->make(CalendarContent::class)->dayColours());
    }
}
