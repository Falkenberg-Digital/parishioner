<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Settings;

use App\Platform\Infrastructure\Settings\OptionalModules;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(OptionalModules::class)]
#[Requirement('FR-REG-001')]
final class OptionalModulesTest extends TestCase
{
    use TenantDatabases;

    public function test_a_module_is_off_until_a_tenant_switches_it_on(): void
    {
        $modules = $this->app->make(OptionalModules::class);

        self::assertSame([], $modules->enabled());
        self::assertFalse($modules->isEnabled(OptionalModules::REGISTRATION));

        $modules->set(OptionalModules::REGISTRATION, true);

        self::assertSame([OptionalModules::REGISTRATION], $modules->enabled());
        self::assertTrue($modules->isEnabled(OptionalModules::REGISTRATION));
        self::assertFalse($this->asTenantB(static fn (): bool => $modules->isEnabled(OptionalModules::REGISTRATION)));

        $modules->set(OptionalModules::REGISTRATION, false);

        self::assertSame([], $modules->enabled());
        self::assertFalse($modules->isEnabled('rosters'));
    }

    public function test_an_unknown_module_cannot_be_switched(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->app->make(OptionalModules::class)->set('rosters', true);
    }
}
