<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\StaffGroupsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Administrators keep the staff groups with their members and keepers, and the absence types (ADR-0093). */
#[CoversClass(StaffGroupsController::class)]
final class StaffGroupsTest extends TestCase
{
    use TenantDatabases;

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    /** @return array<string, int> */
    private function named(SetupKind $kind): array
    {
        $ids = [];
        foreach ($this->app->make(AbsenceSetup::class)->entries($kind) as $entry) {
            $ids[$entry->name ?? '#'.$entry->shipped] = $entry->id;
        }

        return $ids;
    }

    #[Requirement('FR-ABS-005')]
    #[Requirement('FR-ABS-006')]
    #[Requirement('FR-ABS-007')]
    #[Requirement('FR-ADM-022')]
    #[Requirement('FR-ADM-023')]
    public function test_an_administrator_keeps_the_staff_groups_and_the_absence_types(): void
    {
        $admin = $this->administrator();
        $anna = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster'])->id;
        $this->actingAs($admin);

        $this->get(route('admin.staff-groups.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/StaffGroups')
            ->where('groups.0.name', __('staff_groups.shipped.clergy'))
            ->where('groups.0.members', [])
            ->where('groups.0.keepers', [])
            ->where('types.1.name', __('absence_types.shipped.illness_or_accident'))
            ->where('limits', ['name' => 100])
            ->where('accounts.0.id', $admin->id));

        $this->post(route('admin.staff-groups.store', ['kind' => 'staff-groups']), ['name' => 'Chor'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', __('staff_groups.added'));
        $this->post(route('admin.staff-groups.store', ['kind' => 'absence-types']), ['name' => 'Sabbatical'])->assertSessionHasNoErrors();
        $this->post(route('admin.staff-groups.store', ['kind' => 'staff-groups']), ['name' => 'chor'])->assertSessionHasErrors(['name' => __('staff_groups.problem.name_taken')]);
        $this->post(route('admin.staff-groups.store', ['kind' => 'staff-groups']), ['name' => ''])->assertSessionHasErrors('name');
        $groups = $this->named(SetupKind::StaffGroup);
        $types = $this->named(SetupKind::AbsenceType);
        $this->patch(route('admin.staff-groups.update', ['kind' => 'staff-groups', 'entry' => $groups['Chor']]), ['name' => 'Kirchenchor'])->assertSessionHasNoErrors();
        $this->put(route('admin.staff-groups.activate', ['kind' => 'absence-types', 'entry' => $types['Sabbatical']]), ['active' => '0'])->assertSessionHasNoErrors();
        $this->post(route('admin.staff-groups.move', ['kind' => 'staff-groups', 'entry' => $groups['Chor']]), ['step' => -1])->assertRedirect(route('admin.staff-groups.index'));
        $this->put(route('admin.staff-groups.members', $groups['Chor']), ['persons' => [$anna]])->assertSessionHasNoErrors();
        $this->put(route('admin.staff-groups.keepers', $groups['Chor']), ['accounts' => [$admin->id]])->assertSessionHasNoErrors();
        $this->put(route('admin.staff-groups.members', $groups['Chor']), ['persons' => [999999]])->assertNotFound();

        $entries = $this->app->make(AbsenceSetup::class)->entries(SetupKind::StaffGroup);
        $chor = array_values(array_filter($entries, static fn (SetupEntry $entry): bool => $entry->id === $groups['Chor']))[0];
        self::assertSame(['Kirchenchor', 1, [$admin->id]], [$chor->name, $chor->members, $chor->keepers]);
        self::assertSame('Kirchenchor', $entries[8]->name);
        self::assertFalse(array_values(array_filter($this->app->make(AbsenceSetup::class)->entries(SetupKind::AbsenceType), static fn (SetupEntry $entry): bool => $entry->id === $types['Sabbatical']))[0]->active);

        $this->delete(route('admin.staff-groups.destroy', ['kind' => 'absence-types', 'entry' => $types['Sabbatical']]))->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', __('staff_groups.removed'));
        $this->delete(route('admin.staff-groups.destroy', ['kind' => 'absence-types', 'entry' => 999999]))->assertNotFound();
    }

    #[Requirement('FR-ADM-023')]
    public function test_only_an_administrator_opens_the_set_up(): void
    {
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());

        $this->get(route('admin.staff-groups.index'))->assertForbidden();
        $this->post(route('admin.staff-groups.store', ['kind' => 'staff-groups']), ['name' => 'Chor'])->assertForbidden();
    }
}
