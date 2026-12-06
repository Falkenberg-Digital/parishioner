<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\CatalogsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The page of the role and service catalogs (FR-ADM-021, ADR-0049 item 3). */
#[CoversClass(CatalogsController::class)]
#[CoversClass(AuditController::class)]
final class CatalogsTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function catalogs(): BookingCatalogs
    {
        return $this->app->make(BookingCatalogs::class);
    }

    private function entry(CatalogKind $kind, int $position): CatalogEntry
    {
        return $this->catalogs()->entries($kind)[$position];
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_catalogs(): void
    {
        $this->get(route('admin.catalogs.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources)], 'facilities'));
        $this->get(route('admin.catalogs.index'))->assertForbidden();
        $this->post(route('admin.roles.store'), ['name' => 'Kantor'])->assertForbidden();
        $this->post(route('admin.services.store'), ['name' => 'Apéro', 'carries' => 'text'])->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.catalogs.index'))->assertOk();
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('FR-EVT-043')]
    #[Requirement('FR-EVT-044')]
    public function test_the_page_shows_the_defaults_in_the_readers_language_and_the_choices_of_a_service(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->get(route('admin.catalogs.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/Catalogs')
            ->has('roles', 7)
            ->where('roles.0', ['id' => $this->entry(CatalogKind::Role, 0)->id, 'name' => __('catalogs.default.role.reader'), 'default' => true, 'active' => true, 'carries' => null])
            ->has('services', 3)
            ->where('services.1.name', __('catalogs.default.service.childcare'))
            ->where('services.1.carries', 'team')
            ->where('carries', ['team', 'person', 'text'])
            ->where('limits', ['name' => 100]));
    }

    #[Requirement('FR-ADM-021')]
    public function test_an_administrator_adds_renames_moves_and_deactivates_entries(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.roles.store'), ['name' => 'Kantor'])->assertRedirect(route('admin.catalogs.index'))->assertInertiaFlash('toast.message', __('catalogs.added'));
        $this->post(route('admin.services.store'), ['name' => 'Apéro', 'carries' => 'text'])->assertRedirect(route('admin.catalogs.index'));
        $kantor = $this->entry(CatalogKind::Role, 7);
        $apero = $this->entry(CatalogKind::Service, 3);
        self::assertSame('Kantor', $kantor->name);
        self::assertSame(ServiceCarries::Text, $apero->carries);

        $this->patch(route('admin.roles.update', $kantor->id), ['name' => 'Kantorin'])->assertRedirect(route('admin.catalogs.index'))->assertInertiaFlash('toast.message', __('catalogs.saved'));
        $this->patch(route('admin.services.update', $apero->id), ['name' => 'Apéro riche', 'carries' => 'team'])->assertRedirect(route('admin.catalogs.index'));
        $this->post(route('admin.roles.move', $kantor->id), ['step' => -1])->assertRedirect(route('admin.catalogs.index'));
        $this->post(route('admin.services.move', $apero->id), ['step' => -1]);
        $this->put(route('admin.roles.activate', $kantor->id), ['active' => false])->assertRedirect(route('admin.catalogs.index'));
        $this->put(route('admin.services.activate', $apero->id), ['active' => false]);

        $role = $this->entry(CatalogKind::Role, 6);
        self::assertSame(['Kantorin', false], [$role->name, $role->active]);
        $service = $this->entry(CatalogKind::Service, 2);
        self::assertSame(['Apéro riche', ServiceCarries::Team, false], [$service->name, $service->carries, $service->active]);

        $this->put(route('admin.roles.activate', $kantor->id), ['active' => true]);
        $this->post(route('admin.services.move', $apero->id), ['step' => 1]);
        self::assertTrue($this->entry(CatalogKind::Role, 6)->active);
        self::assertSame($apero->id, $this->entry(CatalogKind::Service, 3)->id);
    }

    #[Requirement('FR-BKG-026')]
    #[Requirement('FR-BKG-029')]
    public function test_an_administrator_maintains_block_reasons_and_rental_statuses_and_keeps_released_for_invoicing(): void
    {
        $this->actingAs($this->account([new Grant(Permission::MaintainResources)], 'facilities'));
        $this->post(route('admin.block-reasons.store'), ['name' => 'Schimmel'])->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.catalogs.index'))->assertInertia(fn (Assert $page) => $page
            ->has('blockReasons', 4)
            ->where('blockReasons.0.name', __('catalogs.default.block_reason.renovation'))
            ->has('rentalStatuses', 4)
            ->where('rentalStatuses.2.name', __('catalogs.default.rental_status.released_for_invoicing')));

        $this->post(route('admin.block-reasons.store'), ['name' => 'Schimmel'])->assertRedirect(route('admin.catalogs.index'))->assertInertiaFlash('toast.message', __('catalogs.added'));
        $mould = $this->entry(CatalogKind::BlockReason, 4);
        $this->patch(route('admin.block-reasons.update', $mould->id), ['name' => 'Schimmelbefall'])->assertRedirect(route('admin.catalogs.index'));
        $this->post(route('admin.block-reasons.move', $mould->id), ['step' => -1])->assertRedirect(route('admin.catalogs.index'));
        $this->put(route('admin.block-reasons.activate', $mould->id), ['active' => false])->assertRedirect(route('admin.catalogs.index'));
        self::assertSame(['Schimmelbefall', false], [$this->entry(CatalogKind::BlockReason, 3)->name, $this->entry(CatalogKind::BlockReason, 3)->active]);

        $released = $this->entry(CatalogKind::RentalStatus, 2);
        $this->put(route('admin.rental-statuses.activate', $released->id), ['active' => false])->assertSessionHasErrors(['active' => __('catalogs.problem.needed')]);
        self::assertTrue($this->entry(CatalogKind::RentalStatus, 2)->active);
        $this->patch(route('admin.rental-statuses.update', $mould->id), ['name' => 'Anzahlung'])->assertNotFound();
        $this->post(route('admin.rental-statuses.store'), ['name' => 'Anzahlung'])->assertRedirect(route('admin.catalogs.index'));
        self::assertSame('Anzahlung', $this->entry(CatalogKind::RentalStatus, 4)->name);
    }

    #[Requirement('FR-ADM-021')]
    public function test_a_default_sent_back_with_its_shown_name_keeps_its_language(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $catering = $this->entry(CatalogKind::Service, 0);
        $reader = $this->entry(CatalogKind::Role, 0);

        $this->patch(route('admin.services.update', $catering->id), ['name' => ' '.__('catalogs.default.service.catering').' ', 'carries' => 'team']);
        $this->patch(route('admin.roles.update', $reader->id), ['name' => __('catalogs.default.role.reader')]);

        $service = $this->entry(CatalogKind::Service, 0);
        self::assertNull($service->name);
        self::assertSame(ServiceCarries::Team, $service->carries);
        self::assertNull($this->entry(CatalogKind::Role, 0)->name);

        $this->patch(route('admin.roles.update', $reader->id), ['name' => 'Lektorin']);
        self::assertSame('Lektorin', $this->entry(CatalogKind::Role, 0)->name);
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_the_field_and_an_unknown_entry_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->post(route('admin.roles.store'), ['name' => 'Kantor']);
        $reader = $this->entry(CatalogKind::Role, 0);
        $childcare = $this->entry(CatalogKind::Service, 1);

        $this->post(route('admin.roles.store'), ['name' => 'kantor'])->assertSessionHasErrors(['name' => __('catalogs.problem.name_taken')]);
        $this->post(route('admin.roles.store'), ['name' => str_repeat('a', 101)])->assertSessionHasErrors(['name' => __('catalogs.problem.invalid_name')]);
        $this->post(route('admin.services.store'), ['name' => 'Apéro', 'carries' => 'band'])->assertSessionHasErrors('carries');
        $this->post(route('admin.services.store'), ['name' => str_repeat('a', 101), 'carries' => 'team'])->assertSessionHasErrors(['name' => __('catalogs.problem.invalid_name')]);
        $this->patch(route('admin.roles.update', $reader->id), ['name' => 'KANTOR'])->assertSessionHasErrors(['name' => __('catalogs.problem.name_taken')]);
        $this->patch(route('admin.services.update', $childcare->id), ['name' => '', 'carries' => 'team'])->assertSessionHasErrors('name');
        $this->patch(route('admin.services.update', $childcare->id), ['name' => str_repeat('a', 101), 'carries' => 'person'])->assertSessionHasErrors(['name' => __('catalogs.problem.invalid_name')]);
        self::assertSame(ServiceCarries::Team, $this->entry(CatalogKind::Service, 1)->carries, 'A refused name changes nothing else.');
        $this->post(route('admin.roles.move', $reader->id), ['step' => 2])->assertSessionHasErrors('step');
        $this->put(route('admin.roles.activate', $reader->id), [])->assertSessionHasErrors('active');

        $this->patch(route('admin.roles.update', 999), ['name' => 'X'])->assertNotFound();
        $this->patch(route('admin.services.update', 999), ['name' => 'X', 'carries' => 'team'])->assertNotFound();
        $this->put(route('admin.services.activate', 999), ['active' => false])->assertNotFound();
        $this->post(route('admin.services.move', 999), ['step' => 1])->assertNotFound();
        $this->post(route('admin.roles.move', 999), ['step' => 1])->assertNotFound();
    }

    #[Requirement('FR-ADM-021')]
    public function test_the_audit_trail_names_roles_and_services(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->post(route('admin.roles.store'), ['name' => 'Kantor']);
        $this->put(route('admin.services.activate', $this->entry(CatalogKind::Service, 2)->id), ['active' => false]);

        $this->get(route('admin.audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.subject', __('catalogs.default.service.collection'))
            ->where('records.1.subject', 'Kantor'));
    }
}
