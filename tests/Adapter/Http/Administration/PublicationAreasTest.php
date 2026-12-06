<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\PublicationAreasController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the publication areas (FR-ADM-018, ADR-0063 item 3). */
#[CoversClass(PublicationAreasController::class)]
final class PublicationAreasTest extends TestCase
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
    private function areas(): array
    {
        return $this->app->make(BookingCatalogs::class)->entries(CatalogKind::PublicationArea);
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_areas(): void
    {
        $this->get(route('admin.publication-areas.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.publication-areas.index'))->assertForbidden();
        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website'])->assertForbidden();
        self::assertSame([], $this->areas());

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.publication-areas.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/PublicationAreas')
            ->where('areas', [])
            ->where('parents', [])
            ->where('layers', ['website', 'newsletter'])
            ->where('limits', ['name' => 100]));
    }

    #[Requirement('FR-ADM-018')]
    public function test_an_administrator_adds_areas_and_sub_areas_renames_moves_and_deactivates_them(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website', 'parent' => ''])
            ->assertRedirect(route('admin.publication-areas.index'))->assertInertiaFlash('toast.message', __('catalogs.added'));
        $services = $this->areas()[0];
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'website', 'parent' => $services->id])->assertSessionHasNoErrors();
        $this->post(route('admin.publication-areas.store'), ['name' => 'Wochenbrief', 'layer' => 'newsletter'])->assertSessionHasNoErrors();
        [, $family, $letter] = $this->areas();
        self::assertSame([AreaLayer::Website, $services->id], [$family->layer, $family->parent]);

        $this->patch(route('admin.publication-areas.update', $family->id), ['name' => 'Familie'])
            ->assertRedirect(route('admin.publication-areas.index'))->assertInertiaFlash('toast.message', __('catalogs.saved'));
        $this->post(route('admin.publication-areas.move', $letter->id), ['step' => -1])->assertRedirect(route('admin.publication-areas.index'));
        $this->put(route('admin.publication-areas.activate', $letter->id), ['active' => false])->assertRedirect(route('admin.publication-areas.index'));

        $this->get(route('admin.publication-areas.index'))->assertInertia(fn (Assert $page) => $page
            ->where('areas', [
                ['id' => $services->id, 'name' => 'Gottesdienste', 'layer' => 'website', 'parent' => null, 'active' => true],
                ['id' => $letter->id, 'name' => 'Wochenbrief', 'layer' => 'newsletter', 'parent' => null, 'active' => false],
                ['id' => $family->id, 'name' => 'Familie', 'layer' => 'website', 'parent' => 'Gottesdienste', 'active' => true],
            ])
            ->where('parents', [['id' => $services->id, 'name' => 'Gottesdienste', 'layer' => 'website']]));

        $this->put(route('admin.publication-areas.activate', $letter->id), ['active' => true]);
        self::assertTrue($this->areas()[1]->active);
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_its_field_and_an_unknown_area_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website']);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Wochenbrief', 'layer' => 'newsletter']);
        [$services, $letter] = $this->areas();

        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website'])->assertSessionHasErrors(['name' => __('catalogs.problem.name_taken')]);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'website', 'parent' => $letter->id])->assertSessionHasErrors(['parent' => __('catalogs.problem.invalid_parent')]);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'print'])->assertSessionHasErrors('layer');
        $this->patch(route('admin.publication-areas.update', $services->id), ['name' => str_repeat('a', 101)])->assertSessionHasErrors(['name' => __('catalogs.problem.invalid_name')]);
        $this->post(route('admin.publication-areas.move', $services->id), ['step' => 2])->assertSessionHasErrors('step');

        $this->patch(route('admin.publication-areas.update', 9999), ['name' => 'Taufen'])->assertNotFound();
        $this->put(route('admin.publication-areas.activate', 9999), ['active' => false])->assertNotFound();
        $this->post(route('admin.publication-areas.move', 9999), ['step' => 1])->assertNotFound();
        self::assertCount(2, $this->areas());
    }
}
