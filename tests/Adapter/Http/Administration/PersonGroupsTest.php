<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\PersonGroupsController;
use App\Adapters\Http\Directory\GroupNames;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\ParishPersonGroup;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Administrators keep the person groups and the template of new parishes (FR-DIR-009 to FR-DIR-012, FR-ADM-024). */
#[CoversClass(PersonGroupsController::class)]
#[CoversClass(GroupNames::class)]
final class PersonGroupsTest extends TestCase
{
    use TenantDatabases;

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    /** @return array<string, int> group names to their identifiers, for the groups somebody named */
    private function named(): array
    {
        $ids = [];
        foreach ($this->app->make(PersonGroups::class)->all() as $group) {
            if ($group->name !== null) {
                $ids[$group->name] = $group->id;
            }
        }

        return $ids;
    }

    #[Requirement('FR-DIR-009')]
    #[Requirement('FR-DIR-011')]
    #[Requirement('FR-DIR-012')]
    public function test_an_administrator_keeps_the_groups_of_the_tenant_and_of_a_parish(): void
    {
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->actingAs($this->administrator());

        $this->get(route('admin.person-groups.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/PersonGroups')
            ->where('limits', ['name' => 100])
            ->where('parishes', [['id' => $martin, 'name' => 'St. Martin', 'active' => true]])
            ->where('groups', fn ($groups): bool => collect($groups)->where('parish', $martin)->pluck('name')->all() === array_map(static fn (ParishPersonGroup $group): string => __('person_groups.shipped.'.$group->value), ParishPersonGroup::cases()))
            ->where('template.0.name', __('person_groups.shipped.sacristan')));

        $this->post(route('admin.person-groups.store'), ['name' => 'Chor', 'parish' => (string) $martin])->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', __('person_groups.added'));
        $this->post(route('admin.person-groups.store'), ['name' => 'Sopran', 'parent' => (string) $this->named()['Chor']])->assertSessionHasNoErrors();
        $this->post(route('admin.person-groups.store'), ['name' => 'Jugend'])->assertSessionHasNoErrors();
        $this->post(route('admin.person-groups.store'), ['name' => 'X', 'parish' => '999999'])->assertSessionHasErrors(['parish' => __('person_groups.problem.unknown_parish')]);
        $this->post(route('admin.person-groups.store'), ['name' => ''])->assertSessionHasErrors('name');
        $ids = $this->named();
        $this->patch(route('admin.person-groups.update', $ids['Chor']), ['name' => 'Chor', 'parent' => (string) $ids['Sopran']])->assertSessionHasErrors(['parent' => __('person_groups.problem.own_ancestor')]);
        $this->patch(route('admin.person-groups.update', $ids['Jugend']), ['name' => 'Jugend', 'parent' => (string) $ids['Chor']])->assertSessionHasErrors(['parent' => __('person_groups.problem.other_parish')]);
        $this->patch(route('admin.person-groups.update', $ids['Sopran']), ['name' => 'Soprane', 'parent' => (string) $ids['Chor']])->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', __('person_groups.saved'));
        $this->put(route('admin.person-groups.activate', $ids['Jugend']), ['active' => '0'])->assertSessionHasNoErrors();
        $this->post(route('admin.person-groups.move', $ids['Jugend']), ['step' => '-1'])->assertRedirect(route('admin.person-groups.index'));
        $this->post(route('admin.person-groups.move', $ids['Jugend']), ['step' => '2'])->assertSessionHasErrors('step');
        $this->delete(route('admin.person-groups.destroy', $ids['Chor']))->assertSessionHasErrors(['name' => __('person_groups.problem.has_children')]);
        $this->delete(route('admin.person-groups.destroy', $ids['Soprane'] ?? $ids['Sopran']))->assertInertiaFlash('toast.message', __('person_groups.removed'));
        foreach ([
            fn () => $this->patch(route('admin.person-groups.update', 999_999), ['name' => 'X']),
            fn () => $this->put(route('admin.person-groups.activate', 999_999), ['active' => '1']),
            fn () => $this->post(route('admin.person-groups.move', 999_999), ['step' => '1']),
            fn () => $this->delete(route('admin.person-groups.destroy', 999_999)),
        ] as $missing) {
            $missing()->assertNotFound();
        }

        $groups = collect($this->app->make(PersonGroups::class)->all())->keyBy(static fn (PersonGroup $group): int => $group->id);
        self::assertFalse($groups[$ids['Jugend']]->active);
        self::assertNull($groups[$ids['Jugend']]->parish);
        self::assertSame(0, $groups[$ids['Chor']]->children);
    }

    #[Requirement('FR-ADM-024')]
    public function test_an_administrator_keeps_the_template_new_parishes_start_from(): void
    {
        $this->actingAs($this->administrator());
        $this->get(route('admin.person-groups.index'))->assertOk();
        $first = $this->app->make(PersonGroups::class)->template()[0]->id;

        $this->post(route('admin.person-groups.template.store'), ['template_name' => 'Besuchsdienst'])->assertSessionHasNoErrors();
        $this->post(route('admin.person-groups.template.store'), ['template_name' => ' '])->assertSessionHasErrors('template_name');
        $this->patch(route('admin.person-groups.template.update', $first), ['template_name' => 'Sakristei'])->assertSessionHasNoErrors();
        $this->patch(route('admin.person-groups.template.update', $first), ['template_name' => str_repeat('x', 101)])->assertSessionHasErrors(['template_name' => __('person_groups.problem.invalid_name')]);
        $this->post(route('admin.person-groups.template.move', $first), ['step' => '1'])->assertRedirect(route('admin.person-groups.index'));
        $this->delete(route('admin.person-groups.template.destroy', $first))->assertSessionHasNoErrors();
        foreach ([
            fn () => $this->patch(route('admin.person-groups.template.update', 999_999), ['template_name' => 'X']),
            fn () => $this->post(route('admin.person-groups.template.move', 999_999), ['step' => '1']),
            fn () => $this->delete(route('admin.person-groups.template.destroy', 999_999)),
        ] as $missing) {
            $missing()->assertNotFound();
        }

        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        self::assertIsInt($baden);
        $this->get(route('admin.person-groups.index'))->assertInertia(fn (Assert $page) => $page
            ->where('groups', function ($groups) use ($baden): bool {
                $names = collect($groups)->where('parish', $baden)->pluck('name')->all();

                return ! in_array('Sakristei', $names, true) && end($names) === 'Besuchsdienst';
            }));
    }

    public function test_only_an_administrator_keeps_the_groups(): void
    {
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());

        $this->get(route('admin.person-groups.index'))->assertForbidden();
        $this->post(route('admin.person-groups.store'), ['name' => 'Chor'])->assertForbidden();
    }
}
