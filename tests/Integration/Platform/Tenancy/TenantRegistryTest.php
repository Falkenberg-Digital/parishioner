<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Tenancy;

use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Tenancy\TenantStatus;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(TenantRegistry::class)]
final class TenantRegistryTest extends TestCase
{
    use TenantDatabases;

    private TenantRegistry $registry;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->app->make(TenantRegistry::class);
        $this->at = new DateTimeImmutable('2026-12-06T09:00:00Z');
    }

    #[Requirement('NFR-TEN-001')]
    public function test_a_tenant_is_found_by_any_of_its_host_names_in_any_case_and_with_any_port(): void
    {
        $baden = $this->registry->register('baden', 'st8nl_baden', 'st8nl_baden_app', 'pw', ['baden.example.ch', 'Pfarrei-Baden.example.ch'], $this->at);

        self::assertSame($baden->id, $this->registry->forHost('baden.example.ch')?->id);
        self::assertSame($baden->id, $this->registry->forHost('PFARREI-BADEN.example.ch:443')?->id);
        self::assertSame(['baden.example.ch', 'pfarrei-baden.example.ch'], $this->registry->hosts($baden));
    }

    #[Requirement('NFR-TEN-001')]
    public function test_a_host_that_matches_no_tenant_or_is_no_host_name_finds_nothing(): void
    {
        self::assertNull($this->registry->forHost('unknown.example.ch'));
        self::assertNull($this->registry->forHost('tenant_a.localhost'));
        self::assertNull($this->registry->forHost(''));
    }

    public function test_a_tenant_is_read_back_by_identifier_and_key_with_its_connection_details(): void
    {
        $baden = $this->registry->register('baden', 'st8nl_baden', 'st8nl_baden_app', 'the-password', ['baden.example.ch'], $this->at);

        foreach ([$this->registry->find($baden->id), $this->registry->findByKey('baden')] as $found) {
            self::assertNotNull($found);
            self::assertSame(['baden', TenantStatus::Active, 'st8nl_baden', 'st8nl_baden_app', 'the-password'], [$found->key, $found->status, $found->database, $found->username, $found->password()]);
        }
        self::assertNull($this->registry->find($baden->id + 100));
        self::assertNull($this->registry->findByKey('wettingen'));
    }

    public function test_every_tenant_is_listed_in_the_order_it_was_registered(): void
    {
        $this->registry->register('baden', 'st8nl_baden', 'u', 'pw', ['baden.example.ch'], $this->at);

        self::assertSame(['tenant-a', 'tenant-b', 'baden'], array_map(static fn ($tenant): string => $tenant->key, $this->registry->all()));
    }

    #[Requirement('NFR-TEN-013')]
    public function test_the_password_is_stored_encrypted_with_the_application_key(): void
    {
        $this->registry->register('baden', 'st8nl_baden', 'u', 'plain-password', ['baden.example.ch'], $this->at);
        $stored = DB::connection('central')->table('tenants')->where('key', 'baden')->value('password');

        self::assertIsString($stored);
        self::assertStringNotContainsString('plain-password', $stored);
        self::assertSame('plain-password', decrypt($stored, false));
    }

    #[Requirement('NFR-TEN-013')]
    public function test_the_routing_data_holds_only_what_identifies_a_tenant_and_reaches_its_database(): void
    {
        $columns = static fn (string $table): array => DB::connection('central')->getSchemaBuilder()->getColumnListing($table);

        self::assertEqualsCanonicalizing(['id', 'key', 'status', 'database', 'username', 'password', 'created_at', 'updated_at'], $columns('tenants'));
        self::assertEqualsCanonicalizing(['id', 'tenant_id', 'host', 'created_at'], $columns('tenant_hosts'));
    }

    #[Requirement('NFR-TEN-010')]
    public function test_a_host_name_resolves_to_one_tenant_only(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        $this->registry->register('baden', 'st8nl_baden', 'u', 'pw', ['tenant-a.localhost'], $this->at);
    }

    public function test_a_tenant_needs_a_valid_host_name(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('baden/x is not a host name.'));

        $this->registry->register('baden', 'st8nl_baden', 'u', 'pw', ['baden/x'], $this->at);
    }

    public function test_a_tenant_needs_at_least_one_host_name(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Tenant baden needs at least one host name.'));

        $this->registry->register('baden', 'st8nl_baden', 'u', 'pw', [], $this->at);
    }

    public function test_a_tenant_needs_a_valid_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->registry->register('Baden', 'st8nl_baden', 'u', 'pw', ['baden.example.ch'], $this->at);
    }

    #[Requirement('FR-ADM-001')]
    public function test_a_status_change_is_stored_with_its_time(): void
    {
        $suspended = $this->registry->changeStatus($this->tenantA, TenantStatus::Suspended, $this->at);

        self::assertSame(TenantStatus::Suspended, $suspended->status);
        self::assertSame(TenantStatus::Suspended, $this->registry->find($this->tenantA->id)?->status);
        self::assertSame('2026-12-06 09:00:00', DB::connection('central')->table('tenants')->where('id', $this->tenantA->id)->value('updated_at'));
        self::assertSame(TenantStatus::Active, $this->registry->find($this->tenantB->id)?->status);
    }

    #[Requirement('FR-ADM-001')]
    public function test_a_change_to_the_same_status_is_refused(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Tenant tenant-a cannot change from active to active.'));

        $this->registry->changeStatus($this->tenantA, TenantStatus::Active, $this->at);
    }
}
