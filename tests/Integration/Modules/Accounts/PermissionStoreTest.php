<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Domain\Grants;
use App\Modules\Accounts\Infrastructure\ParishTable;
use App\Modules\Accounts\Infrastructure\PermissionStore;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The grants of a tenant's accounts in its database, and the parishes they name (ADR-0034). */
#[CoversClass(PermissionStore::class)]
#[CoversClass(ParishTable::class)]
#[CoversClass(Grant::class)]
#[CoversClass(ParishSummary::class)]
#[CoversClass(Permission::class)]
#[UsesClass(Grants::class)]
final class PermissionStoreTest extends TestCase
{
    use TenantDatabases;

    private function permissions(): Permissions
    {
        return $this->app->make(Permissions::class);
    }

    private function parishes(): Parishes
    {
        return $this->app->make(Parishes::class);
    }

    #[Requirement('FR-ADM-006')]
    #[Requirement('NFR-SEC-011')]
    public function test_a_new_account_holds_no_permission(): void
    {
        $account = AccountFactory::new()->create()->id;

        self::assertSame([], $this->permissions()->held($account));
        self::assertSame([], $this->permissions()->grantsOf($account));
        foreach (Permission::cases() as $permission) {
            self::assertFalse($this->permissions()->allows($account, $permission));
        }
        self::assertFalse($this->permissions()->allows(404, Permission::AdministerTenant), 'no such account');
    }

    #[Requirement('FR-ADM-007')]
    #[Requirement('NFR-SEC-013')]
    public function test_a_grant_reaches_the_whole_tenant_or_only_its_parishes(): void
    {
        $baden = $this->parishes()->add('Baden', 'BAD');
        $wettingen = $this->parishes()->add('Wettingen', 'WET');
        $account = AccountFactory::new()->create()->id;

        $this->permissions()->replace($account, [
            new Grant(Permission::ManageNews),
            new Grant(Permission::CreateBookings, [$baden]),
        ]);

        self::assertTrue($this->permissions()->allows($account, Permission::ManageNews));
        self::assertTrue($this->permissions()->allows($account, Permission::ManageNews, $wettingen));
        self::assertTrue($this->permissions()->allows($account, Permission::CreateBookings, $baden));
        self::assertFalse($this->permissions()->allows($account, Permission::CreateBookings, $wettingen));
        self::assertFalse($this->permissions()->allows($account, Permission::CreateBookings), 'a tenant-wide record needs a tenant-wide grant');
        self::assertFalse($this->permissions()->allows($account, Permission::AdministerTenant));
        self::assertEquals([Permission::CreateBookings, Permission::ManageNews], $this->permissions()->held($account));
        self::assertEquals([new Grant(Permission::CreateBookings, [$baden]), new Grant(Permission::ManageNews)], $this->permissions()->grantsOf($account));
    }

    #[Requirement('FR-ADM-009')]
    #[Requirement('NFR-SEC-014')]
    public function test_replacing_the_grants_withdraws_what_is_not_named_again(): void
    {
        $baden = $this->parishes()->add('Baden', 'BAD');
        $wettingen = $this->parishes()->add('Wettingen', 'WET');
        $account = AccountFactory::new()->create()->id;
        $other = AccountFactory::new()->create()->id;
        $this->permissions()->replace($account, [new Grant(Permission::ManageNews), new Grant(Permission::EditAllBookings, [$baden, $wettingen])]);
        $this->permissions()->replace($other, [new Grant(Permission::ManageNews)]);

        $this->permissions()->replace($account, [new Grant(Permission::EditAllBookings, [$wettingen, $wettingen])]);

        self::assertFalse($this->permissions()->allows($account, Permission::ManageNews));
        self::assertFalse($this->permissions()->allows($account, Permission::EditAllBookings, $baden));
        self::assertTrue($this->permissions()->allows($account, Permission::EditAllBookings, $wettingen));
        self::assertTrue($this->permissions()->allows($other, Permission::ManageNews), 'another account keeps its grants');

        $this->permissions()->replace($account, []);
        self::assertSame([], $this->permissions()->held($account));
        self::assertSame(1, DB::table('account_permissions')->count());
        self::assertSame(0, DB::table('account_permission_parishes')->count());
    }

    public function test_a_grant_for_a_parish_that_does_not_exist_changes_nothing(): void
    {
        $baden = $this->parishes()->add('Baden', 'BAD');
        $account = AccountFactory::new()->create()->id;
        $this->permissions()->replace($account, [new Grant(Permission::ManageNews)]);

        try {
            $this->permissions()->replace($account, [new Grant(Permission::CreateBookings, [$baden, $baden + 100])]);
            self::fail('The unknown parish was accepted.');
        } catch (InvalidArgumentException) {
        }

        self::assertEquals([new Grant(Permission::ManageNews)], $this->permissions()->grantsOf($account));
    }

    #[Requirement('FR-USR-033')]
    #[Requirement('NFR-SEC-011')]
    public function test_an_account_that_is_not_active_holds_nothing_but_keeps_its_grants(): void
    {
        $account = AccountFactory::new()->withStatus(AccountStatus::Deactivated)->create()->id;
        $this->permissions()->replace($account, [new Grant(Permission::ManageNews)]);

        self::assertFalse($this->permissions()->allows($account, Permission::ManageNews));
        self::assertSame([], $this->permissions()->held($account));
        self::assertEquals([new Grant(Permission::ManageNews)], $this->permissions()->grantsOf($account));
    }

    #[Requirement('NFR-TEN-001')]
    public function test_grants_and_parishes_stay_in_their_tenant(): void
    {
        $account = AccountFactory::new()->create()->id;
        $this->parishes()->add('Baden', 'BAD');
        $this->permissions()->replace($account, [new Grant(Permission::AdministerTenant)]);

        $this->asTenantB(function () use ($account): void {
            self::assertSame([], $this->parishes()->all());
            self::assertFalse($this->permissions()->allows($account, Permission::AdministerTenant));
        });
    }

    public function test_parishes_are_listed_in_their_order_then_by_name(): void
    {
        $wettingen = $this->parishes()->add('Wettingen', 'WET');
        $baden = $this->parishes()->add('Baden', 'BAD');
        $ennetbaden = $this->parishes()->add('Ennetbaden', 'ENB');
        DB::table('parishes')->where('id', $wettingen)->update(['display_order' => 1]);
        DB::table('parishes')->where('id', $ennetbaden)->update(['active' => false]);

        self::assertEquals([
            new ParishSummary($wettingen, 'Wettingen', 'WET', true),
            new ParishSummary($baden, 'Baden', 'BAD', true),
            new ParishSummary($ennetbaden, 'Ennetbaden', 'ENB', false),
        ], $this->parishes()->all());
    }

    public function test_every_permission_has_a_label_key(): void
    {
        self::assertSame('permission.tenant.administer', Permission::AdministerTenant->label());
        self::assertTrue(new Grant(Permission::ManageNews)->wholeTenant());
        self::assertFalse(new Grant(Permission::ManageNews, [1])->wholeTenant());
    }

    #[Requirement('FR-ADM-003')]
    public function test_a_deactivated_parish_stays_on_a_grant_and_is_never_added(): void
    {
        $account = AccountFactory::new()->create()->id;
        $baden = $this->parishes()->add('Baden', 'BAD');
        $wettingen = $this->parishes()->add('Wettingen', 'WET');
        $this->parishes()->add('Brugg', 'BRU');
        self::assertIsInt($baden);
        self::assertIsInt($wettingen);
        $this->permissions()->replace($account, [new Grant(Permission::ManageNews, [$baden])]);
        $this->parishes()->setActive($baden, false);
        $this->parishes()->setActive($wettingen, false);

        $this->permissions()->replace($account, [new Grant(Permission::ManageNews, [$baden]), new Grant(Permission::CreateBookings)]);
        self::assertEquals([new Grant(Permission::ManageNews, [$baden]), new Grant(Permission::CreateBookings)], $this->sorted($this->permissions()->grantsOf($account)));

        foreach ([[new Grant(Permission::ManageNews, [$baden, $wettingen])], [new Grant(Permission::CreateBookings, [$baden])]] as $grants) {
            try {
                $this->permissions()->replace($account, $grants);
                self::fail('A deactivated parish was added to a grant.');
            } catch (InvalidArgumentException) {
                self::assertCount(2, $this->permissions()->grantsOf($account));
            }
        }
    }

    /**
     * @param  list<Grant>  $grants
     * @return list<Grant>
     */
    private function sorted(array $grants): array
    {
        usort($grants, static fn (Grant $a, Grant $b): int => count($b->parishes) <=> count($a->parishes));

        return $grants;
    }
}
