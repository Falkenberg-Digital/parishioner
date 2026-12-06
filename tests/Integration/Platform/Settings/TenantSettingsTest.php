<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Settings;

use App\Platform\Infrastructure\Settings\TenantSettings;
use Illuminate\Database\QueryException;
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

    #[Requirement('FR-ADM-030')]
    public function test_saving_several_values_keeps_every_previous_value_when_one_fails(): void
    {
        $settings = $this->app->make(TenantSettings::class);
        $settings->putMany(['locale.default' => 'de_CH', 'time.zone' => 'Europe/Zurich']);

        try {
            $settings->putMany(['locale.default' => 'fr_CH', 'time.zone' => 'Europe/Paris', str_repeat('k', 101) => 'too long a key']);
            self::fail('A key longer than the column was stored.');
        } catch (QueryException) {
        }

        self::assertSame(['locale.default' => 'de_CH', 'time.zone' => 'Europe/Zurich'], $settings->many(['locale.default', 'time.zone']));
    }
}
