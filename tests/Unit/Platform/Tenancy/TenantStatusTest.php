<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\TenantStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(TenantStatus::class)]
final class TenantStatusTest extends TestCase
{
    #[Requirement('FR-ADM-002')]
    public function test_only_an_active_tenant_is_served(): void
    {
        self::assertTrue(TenantStatus::Active->isServed());
        self::assertFalse(TenantStatus::Suspended->isServed());
        self::assertFalse(TenantStatus::Closed->isServed());
    }

    /** @return iterable<string, array{TenantStatus, TenantStatus, bool}> */
    public static function changes(): iterable
    {
        foreach (TenantStatus::cases() as $from) {
            foreach (TenantStatus::cases() as $to) {
                yield "{$from->value} to {$to->value}" => [$from, $to, $from !== $to];
            }
        }
    }

    #[DataProvider('changes')]
    #[Requirement('FR-ADM-001')]
    public function test_a_tenant_moves_between_any_two_different_statuses(TenantStatus $from, TenantStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->mayChangeTo($to));
    }

    #[Requirement('FR-ADM-001')]
    public function test_the_statuses_are_active_suspended_and_closed(): void
    {
        self::assertSame(['active', 'suspended', 'closed'], array_map(static fn (TenantStatus $status): string => $status->value, TenantStatus::cases()));
    }
}
