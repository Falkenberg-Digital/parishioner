<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\PlatformServiceProvider;
use App\Platform\Release\ReleaseName;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\TestCase;

/** ADR-0021, ADR-0022: the platform names the release and offers the provisioning command. */
#[CoversClass(PlatformServiceProvider::class)]
#[UsesClass(ReleaseName::class)]
#[UsesClass(ProvisionDatabaseCommand::class)]
#[UsesClass(AppServiceProvider::class)]
#[UsesClass(FortifyServiceProvider::class)]
#[Requirement('NFR-OPS-011')]
final class PlatformServiceProviderTest extends TestCase
{
    public function test_the_release_name_is_read_from_the_application_root_once(): void
    {
        $name = $this->app->make(ReleaseName::class);

        self::assertSame('development', $name->current());
        self::assertSame($name, $this->app->make(ReleaseName::class));
    }

    public function test_the_console_offers_the_provisioning_command(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        self::assertArrayHasKey('platform:provision-database', $commands);
        self::assertInstanceOf(ProvisionDatabaseCommand::class, $commands['platform:provision-database']);
    }
}
