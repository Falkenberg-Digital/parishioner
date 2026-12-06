<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\ParishesController;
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

/** Administrators keep the parishes and regions; selectors offer regions as a shortcut (FR-ADM-003, ADR-0039). */
#[CoversClass(ParishesController::class)]
#[CoversClass(AccountsController::class)]
#[CoversClass(AuditController::class)]
#[Requirement('FR-ADM-003')]
final class ParishesTest extends TestCase
{
    use TenantDatabases;

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    private function parishes(): Parishes
    {
        return $this->app->make(Parishes::class);
    }

    /** @return array<string, int> parish names to their identifiers */
    private function ids(): array
    {
        $ids = [];
        foreach ($this->parishes()->all() as $parish) {
            $ids[$parish->name] = $parish->id;
        }

        return $ids;
    }

    public function test_an_administrator_adds_parishes_and_regions_and_groups_them(): void
    {
        $this->actingAs($this->administrator());

        $this->post(route('admin.regions.store'), ['region_name' => 'Limmattal'])->assertRedirect(route('admin.parishes.index'));
        $region = $this->parishes()->regions()[0]->id;
        $this->post(route('admin.parishes.store'), ['name' => 'Baden', 'short_code' => 'bad', 'region' => $region])->assertSessionHasNoErrors();
        $this->post(route('admin.parishes.store'), ['name' => 'Brugg', 'short_code' => 'BRU', 'region' => ''])->assertSessionHasNoErrors();
        $this->patch(route('admin.parishes.update', $this->ids()['Brugg']), ['name' => 'Brugg-Windisch', 'region' => $region])->assertSessionHasNoErrors();

        $this->get(route('admin.parishes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Parishes')
            ->where('regions', [['id' => $region, 'name' => 'Limmattal', 'active' => true]])
            ->where('parishes', [
                ['id' => $this->ids()['Baden'], 'name' => 'Baden', 'shortCode' => 'BAD', 'active' => true, 'region' => $region],
                ['id' => $this->ids()['Brugg-Windisch'], 'name' => 'Brugg-Windisch', 'shortCode' => 'BRU', 'active' => true, 'region' => $region],
            ])
            ->where('limits', ['name' => 100, 'shortCode' => 10]));
        $this->get(route('admin.audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.action', 'parishes.changed')
            ->where('records.0.subject', 'Brugg-Windisch')
            ->where('records.3.action', 'regions.added')
            ->where('records.3.subject', 'Limmattal'));
    }

    public function test_a_refused_value_is_reported_on_its_field(): void
    {
        $this->actingAs($this->administrator());
        $this->post(route('admin.parishes.store'), ['name' => 'Baden', 'short_code' => 'BAD']);
        $this->post(route('admin.regions.store'), ['region_name' => 'Limmattal']);

        $this->post(route('admin.parishes.store'), ['name' => 'Baden 2', 'short_code' => 'bad'])->assertSessionHasErrors(['short_code' => __('admin.parishes.problem.short_code_taken')]);
        $this->post(route('admin.parishes.store'), ['name' => 'Baden 2', 'short_code' => 'B-2'])->assertSessionHasErrors(['short_code' => __('admin.parishes.problem.invalid_short_code')]);
        $this->post(route('admin.parishes.store'), ['name' => str_repeat('x', 101), 'short_code' => 'B2'])->assertSessionHasErrors(['name' => __('admin.parishes.problem.invalid_name')]);
        $this->post(route('admin.parishes.store'), ['name' => 'Baden 2', 'short_code' => 'B2', 'region' => 999])->assertSessionHasErrors(['region' => __('admin.parishes.problem.unknown_region')]);
        $this->post(route('admin.parishes.store'), ['short_code' => 'B2'])->assertSessionHasErrors('name');
        $this->patch(route('admin.parishes.update', $this->ids()['Baden']), ['name' => 'Baden', 'region' => 999])->assertSessionHasErrors(['region' => __('admin.parishes.problem.unknown_region')]);
        $this->patch(route('admin.parishes.update', $this->ids()['Baden']), ['name' => ' ', 'region' => null])->assertSessionHasErrors('name');
        $this->post(route('admin.regions.store'), ['region_name' => 'Limmattal'])->assertSessionHasErrors(['region_name' => __('admin.parishes.problem.region_name_taken')]);
        $this->patch(route('admin.regions.update', $this->parishes()->regions()[0]->id), ['region_name' => str_repeat('x', 101)])->assertSessionHasErrors(['region_name' => __('admin.parishes.problem.invalid_name')]);
        $this->put(route('admin.parishes.activate', $this->ids()['Baden']), ['active' => '0'])->assertSessionHasErrors(['active' => __('admin.parishes.problem.last_active_parish')]);
        $this->post(route('admin.parishes.move', $this->ids()['Baden']), ['step' => 2])->assertSessionHasErrors('step');

        self::assertSame(['Baden'], array_keys($this->ids()));
        self::assertSame('Limmattal', $this->parishes()->regions()[0]->name);
    }

    public function test_parishes_and_regions_are_reordered_deactivated_and_reactivated(): void
    {
        $this->actingAs($this->administrator());
        foreach (['Aarau' => 'AAR', 'Baden' => 'BAD', 'Cham' => 'CHA'] as $name => $code) {
            $this->post(route('admin.parishes.store'), ['name' => $name, 'short_code' => $code]);
        }
        $this->post(route('admin.regions.store'), ['region_name' => 'North']);
        $this->post(route('admin.regions.store'), ['region_name' => 'South']);
        [$north, $south] = array_map(static fn ($region): int => $region->id, $this->parishes()->regions());

        $this->post(route('admin.parishes.move', $this->ids()['Cham']), ['step' => -1])->assertRedirect(route('admin.parishes.index'));
        $this->post(route('admin.parishes.move', $this->ids()['Aarau']), ['step' => '1']);
        $this->post(route('admin.regions.move', $south), ['step' => -1])->assertRedirect(route('admin.parishes.index'));
        $this->put(route('admin.parishes.activate', $this->ids()['Baden']), ['active' => false])->assertSessionHasNoErrors();
        $this->put(route('admin.regions.activate', $north), ['active' => '0'])->assertSessionHasNoErrors();
        $this->patch(route('admin.regions.update', $north), ['region_name' => 'Northern'])->assertSessionHasNoErrors();

        self::assertSame(['Cham', 'Aarau', 'Baden'], array_keys($this->ids()));
        self::assertSame([['South', true], ['Northern', false]], array_map(static fn ($region): array => [$region->name, $region->active], $this->parishes()->regions()));
        self::assertFalse($this->parishes()->all()[2]->active);

        $this->put(route('admin.parishes.activate', $this->ids()['Baden']), ['active' => true]);
        $this->put(route('admin.regions.activate', $north), ['active' => 1]);
        self::assertTrue($this->parishes()->all()[2]->active);
        self::assertTrue($this->parishes()->regions()[1]->active);
    }

    public function test_an_unknown_parish_or_region_is_not_found(): void
    {
        $this->actingAs($this->administrator());

        $this->patch(route('admin.parishes.update', 999), ['name' => 'X'])->assertNotFound();
        $this->put(route('admin.parishes.activate', 999), ['active' => '0'])->assertNotFound();
        $this->post(route('admin.parishes.move', 999), ['step' => 1])->assertNotFound();
        $this->patch(route('admin.regions.update', 999), ['region_name' => 'X'])->assertNotFound();
        $this->put(route('admin.regions.activate', 999), ['active' => '0'])->assertNotFound();
        $this->post(route('admin.regions.move', 999), ['step' => 1])->assertNotFound();
    }

    #[Requirement('NFR-SEC-013')]
    public function test_the_grant_form_offers_active_regions_and_keeps_a_deactivated_parish(): void
    {
        $admin = $this->administrator();
        $north = $this->parishes()->addRegion('North');
        $closed = $this->parishes()->addRegion('Closed');
        self::assertIsInt($north);
        self::assertIsInt($closed);
        $baden = $this->parishes()->add('Baden', 'BAD', $north);
        $wettingen = $this->parishes()->add('Wettingen', 'WET', $north);
        $this->parishes()->setRegionActive($closed, false);
        $account = AccountFactory::new()->create();
        $this->actingAs($admin)->put(route('admin.accounts.permissions', $account->id), ['grants' => [['permission' => 'news.manage', 'parishes' => [$baden]]]])->assertSessionHasNoErrors();
        $this->parishes()->setActive($baden, false);

        $this->get(route('admin.accounts.show', $account->id))->assertInertia(fn (Assert $page) => $page
            ->where('regions', [['id' => $north, 'name' => 'North']])
            ->where('parishes', [
                ['id' => $baden, 'name' => 'Baden', 'active' => false, 'region' => $north],
                ['id' => $wettingen, 'name' => 'Wettingen', 'active' => true, 'region' => $north],
            ]));
        $this->put(route('admin.accounts.permissions', $account->id), ['grants' => [['permission' => 'news.manage', 'parishes' => [$baden, $wettingen]]]])->assertSessionHasNoErrors();
        $this->put(route('admin.accounts.permissions', $account->id), ['grants' => [['permission' => 'bookings.create', 'parishes' => [$baden]]]])
            ->assertSessionHasErrors(['grants' => __('admin.accounts.unknown_parish')]);
    }

    #[Requirement('NFR-SEC-015')]
    public function test_the_page_is_closed_to_accounts_that_do_not_administer_the_tenant(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();

        $this->actingAs($account)->get(route('admin.parishes.index'))->assertForbidden();
        $this->actingAs($account)->post(route('admin.parishes.store'), ['name' => 'Baden', 'short_code' => 'BAD'])->assertForbidden();
        $this->actingAs($account)->post(route('admin.regions.store'), ['region_name' => 'North'])->assertForbidden();
        self::assertSame([], $this->parishes()->all());
    }
}
