<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Settings;

use App\Platform\Infrastructure\Settings\TenantSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(TenantSettings::class)]
#[Requirement('NFR-TEN-005')]
final class TenantSettingsTest extends TestCase
{
    use TenantDatabases;

    public function test_each_tenant_keeps_its_own_values(): void
    {
        $settings = $this->app->make(TenantSettings::class);

        self::assertNull($settings->get('tenant.name'));
        $settings->put('tenant.name', 'Pfarrei Baden');
        $settings->put('tenant.name', 'Pfarrei Baden-Wettingen');
        $this->asTenantB(static fn () => $settings->put('tenant.name', 'Kirchgemeinde B'));

        self::assertSame('Pfarrei Baden-Wettingen', $settings->get('tenant.name'));
        self::assertSame('Kirchgemeinde B', $this->asTenantB(static fn (): ?string => $settings->get('tenant.name')));
    }
}
