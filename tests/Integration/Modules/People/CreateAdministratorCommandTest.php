<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\People\Infrastructure\CreateAdministratorCommand;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The first administrator of a tenant, created by an operator (ADR-0034 item 6). */
#[CoversClass(CreateAdministratorCommand::class)]
final class CreateAdministratorCommandTest extends TestCase
{
    use TenantDatabases;

    /** @return array<string, mixed> */
    private function arguments(array $options = []): array
    {
        return [
            'tenant' => 'tenant-b',
            '--first-name' => 'Anna',
            '--last-name' => 'Muster',
            '--email' => 'anna@example.ch',
            '--username' => 'anna.muster',
            '--operator' => 'ops@example.ch',
            ...$options,
        ];
    }

    #[Requirement('FR-ADM-005')]
    #[Requirement('NFR-OPS-020')]
    public function test_the_command_creates_an_administrator_with_a_one_time_password_in_the_tenant(): void
    {
        self::assertSame(0, Artisan::call('accounts:create-administrator', $this->arguments()));
        $output = Artisan::output();
        self::assertStringContainsString('tenant-b: administrator anna.muster created.', $output);
        self::assertSame(1, preg_match('/One-time password, shown once: (\S+)/', $output, $match));

        $this->asTenantB(function () use ($match): void {
            $account = $this->app->make(Accounts::class)->findByUsername('anna.muster');
            self::assertNotNull($account);
            self::assertTrue($account->mustChangePassword);
            self::assertSame('Anna Muster', $this->app->make(People::class)->displayName($account->personId));
            self::assertEquals([new Grant(Permission::AdministerTenant)], $this->app->make(Permissions::class)->grantsOf($account->id));
            self::assertTrue(Hash::check($match[1], (string) DB::table('accounts')->where('id', $account->id)->value('password')));
            self::assertSame(
                ['ops@example.ch'],
                array_values(array_unique(array_map(
                    static fn (AuditRecord $record): ?string => $record->actorLabel,
                    $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records,
                ))),
                'the operator acts in the tenant\'s trail',
            );
        });
        self::assertNull($this->app->make(Accounts::class)->findByUsername('anna.muster'), 'tenant A is untouched');
        self::assertSame(
            ['ops@example.ch', 'accounts.create-administrator', 'succeeded'],
            array_values((array) DB::connection('central')->table('platform_operations')->select('operator', 'action', 'outcome')->first()),
        );
    }

    /** The tests' own cache is in memory; on a server it is a table of the tenant's database. */
    #[Requirement('FR-ADM-005')]
    public function test_the_account_is_kept_when_the_cache_is_in_the_database(): void
    {
        config(['cache.default' => 'database']);
        $this->app->make(Tenancy::class)->set($this->tenantA);
        $this->app->make(Repository::class)->get('opens the connection of the tenant set before');

        self::assertSame(0, Artisan::call('accounts:create-administrator', $this->arguments()));

        $this->asTenantB(function (): void {
            self::assertNotNull($this->app->make(Accounts::class)->findByUsername('anna.muster'));
        });
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'no username' => [['--username' => ' '], '--username is required.'];
        yield 'no operator' => [['--operator' => null], '--operator is required.'];
        yield 'unknown tenant' => [['tenant' => 'nowhere'], 'No tenant is registered under that key.'];
    }

    #[DataProvider('refusals')]
    public function test_the_command_refuses_incomplete_input(array $options, string $error): void
    {
        $this->artisan('accounts:create-administrator', $this->arguments($options))->expectsOutputToContain($error)->assertFailed();

        self::assertSame(0, $this->asTenantB(static fn (): int => DB::table('accounts')->count()));
        self::assertSame(0, DB::connection('central')->table('platform_operations')->count());
    }

    public function test_a_refused_account_leaves_no_person_behind_and_is_recorded_as_failed(): void
    {
        $this->artisan('accounts:create-administrator', $this->arguments(['--username' => 'no spaces allowed']))->assertFailed();

        self::assertSame([0, 0], $this->asTenantB(static fn (): array => [DB::table('accounts')->count(), DB::table('people')->count()]));
        self::assertSame('failed', DB::connection('central')->table('platform_operations')->value('outcome'));
    }
}
