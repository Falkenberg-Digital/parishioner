<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Domain\Grants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The evaluation of grants (ADR-0034 item 3) on named cases; the property test covers the rest. */
#[CoversClass(Grants::class)]
#[CoversClass(Grant::class)]
#[CoversClass(Permission::class)]
final class GrantsTest extends TestCase
{
    /** @return iterable<string, array{bool, array<string, list<int>>, string, ?int, bool}> */
    public static function requests(): iterable
    {
        yield 'no grant' => [true, [], 'bookings.create', null, false];
        yield 'another permission' => [true, ['news.manage' => []], 'bookings.create', null, false];
        yield 'whole tenant, record of no parish' => [true, ['bookings.create' => []], 'bookings.create', null, true];
        yield 'whole tenant, record of a parish' => [true, ['bookings.create' => []], 'bookings.create', 7, true];
        yield 'parish scope, its parish' => [true, ['bookings.create' => [3, 7]], 'bookings.create', 7, true];
        yield 'parish scope, another parish' => [true, ['bookings.create' => [3, 7]], 'bookings.create', 8, false];
        yield 'parish scope, record of no parish' => [true, ['bookings.create' => [3]], 'bookings.create', null, false];
        yield 'inactive account' => [false, ['bookings.create' => []], 'bookings.create', null, false];
    }

    /** @param array<string, list<int>> $grants */
    #[DataProvider('requests')]
    #[Requirement('NFR-SEC-011')]
    #[Requirement('NFR-SEC-013')]
    #[Requirement('FR-ADM-007')]
    public function test_a_request_is_allowed_only_by_a_grant_that_reaches_it(bool $active, array $grants, string $permission, ?int $parish, bool $allowed): void
    {
        self::assertSame($allowed, (new Grants($active, $grants))->allows($permission, $parish));
    }

    #[Requirement('NFR-SEC-015')]
    public function test_an_active_account_holds_the_permissions_it_has_a_grant_of(): void
    {
        self::assertSame(['news.manage', 'bookings.create'], (new Grants(true, ['news.manage' => [], 'bookings.create' => [2]]))->held());
        self::assertSame([], (new Grants(false, ['news.manage' => []]))->held());
    }

    public function test_the_permission_set_has_stable_keys_and_labels(): void
    {
        self::assertSame(
            ['bookings.create', 'bookings.edit-own', 'bookings.edit-all', 'bookings.delete', 'rooms.approve', 'equipment.approve', 'rentals.release', 'resources.maintain', 'news.manage', 'tenant.administer', 'people.maintain', 'people.contact-data'],
            array_map(static fn (Permission $permission): string => $permission->value, Permission::cases()),
        );
        self::assertSame('permission.news.manage', Permission::ManageNews->label());
        self::assertTrue((new Grant(Permission::ManageNews))->wholeTenant());
        self::assertFalse((new Grant(Permission::ManageNews, [1]))->wholeTenant());
    }
}
