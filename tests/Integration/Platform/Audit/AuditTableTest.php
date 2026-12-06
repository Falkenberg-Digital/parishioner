<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Audit;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Platform\Audit\AuditChannel;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditPage;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The tenant's audit trail: what it records, from which context, and how it is searched (ADR-0035). */
#[CoversClass(AuditTable::class)]
#[CoversClass(AuditContext::class)]
#[CoversClass(AuditRecord::class)]
#[CoversClass(AuditFilter::class)]
#[CoversClass(AuditPage::class)]
#[CoversClass(AuditChannel::class)]
#[CoversClass(TenantSettings::class)]
final class AuditTableTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
    }

    private function trail(): AuditTrail
    {
        return $this->app->make(AuditTrail::class);
    }

    private function context(): AuditContext
    {
        return $this->app->make(AuditContext::class);
    }

    /** @return list<AuditRecord> */
    private function records(AuditFilter $filter = new AuditFilter): array
    {
        return $this->trail()->search($filter, 1, 100)->records;
    }

    #[Requirement('NFR-SEC-037')]
    public function test_a_record_states_the_action_the_record_the_values_the_time_and_the_source(): void
    {
        $this->trail()->record('settings.changed', 'setting', 'session.idle_minutes', ['value' => '30'], ['value' => '60 Minuten – lang']);

        [$record] = $this->records();
        self::assertEquals(new AuditRecord(
            $record->id,
            new DateTimeImmutable('2026-12-07T08:00:00Z'),
            'settings.changed',
            null,
            AuditContext::SYSTEM,
            'setting',
            'session.idle_minutes',
            ['value' => '30'],
            ['value' => '60 Minuten – lang'],
            AuditChannel::Console,
            null,
        ), $record);
    }

    #[Requirement('NFR-SEC-037')]
    public function test_the_actor_and_source_come_from_the_context(): void
    {
        $account = AccountFactory::new()->create();

        $this->context()->operator('ops@example.ch');
        $this->trail()->record('accounts.opened', 'account', 7);
        $this->context()->drain();
        $this->trail()->record('accounts.opened', 'account', 8);
        $this->context()->web('192.0.2.1');
        $this->trail()->record('accounts.opened', 'account', 9);
        $this->actingAs($account);
        $this->trail()->record('accounts.opened', 'account', 10);

        self::assertSame([
            [$account->id, null, AuditChannel::Web, '192.0.2.1', '10'],
            [null, null, AuditChannel::Web, '192.0.2.1', '9'],
            [null, 'system', AuditChannel::Drain, null, '8'],
            [null, 'ops@example.ch', AuditChannel::Console, null, '7'],
        ], array_map(static fn (AuditRecord $record): array => [$record->actorAccount, $record->actorLabel, $record->channel, $record->address, $record->subjectId], $this->records()));
    }

    public function test_a_signed_in_account_outside_a_web_request_is_not_taken_as_the_actor(): void
    {
        $this->actingAs(AccountFactory::new()->create());

        $this->trail()->record('accounts.opened', 'account', 7);

        self::assertNull($this->records()[0]->actorAccount);
    }

    #[Requirement('NFR-SEC-037')]
    public function test_a_change_that_rolls_back_leaves_no_record(): void
    {
        try {
            DB::transaction(function (): void {
                $this->app->make(TenantSettings::class)->put('tenant.name', 'Baden');
                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
        }

        self::assertSame([], $this->records());
        self::assertNull($this->app->make(TenantSettings::class)->get('tenant.name'));
    }

    #[Requirement('FR-ADM-029')]
    public function test_a_setting_change_records_both_values_and_an_unchanged_value_records_nothing(): void
    {
        $settings = $this->app->make(TenantSettings::class);

        $settings->put('session.idle_minutes', '30');
        $settings->put('session.idle_minutes', '30');
        $settings->put('session.idle_minutes', '60');

        self::assertSame(
            [[['value' => '30'], ['value' => '60']], [['value' => null], ['value' => '30']]],
            array_map(static fn (AuditRecord $record): array => [$record->before, $record->after], $this->records()),
        );
    }

    #[Requirement('FR-ADM-029')]
    public function test_a_permission_change_records_the_previous_and_new_grants(): void
    {
        $account = AccountFactory::new()->create()->id;
        $permissions = $this->app->make(Permissions::class);

        $permissions->replace($account, [new Grant(Permission::ManageNews)]);
        $permissions->replace($account, [new Grant(Permission::ManageNews)]);
        $permissions->replace($account, [new Grant(Permission::AdministerTenant), new Grant(Permission::ManageNews)]);

        $records = $this->records(new AuditFilter(action: 'accounts.permissions-changed'));
        self::assertCount(2, $records);
        self::assertSame((string) $account, $records[0]->subjectId);
        self::assertSame(['grants' => ['news.manage' => []]], $records[0]->before);
        self::assertSame(['grants' => ['news.manage' => [], 'tenant.administer' => []]], $records[0]->after);
        self::assertSame(['grants' => []], $records[1]->before);
    }

    #[Requirement('FR-ADM-034')]
    public function test_the_trail_is_filtered_by_actor_action_and_time_span_and_read_in_pages(): void
    {
        $anna = AccountFactory::new()->create();
        $bruno = AccountFactory::new()->create();
        $this->context()->web('192.0.2.1');
        foreach ([[$anna, 'accounts.signed-in'], [$bruno, 'accounts.signed-in'], [$anna, 'settings.changed']] as [$account, $action]) {
            $this->actingAs($account);
            $this->trail()->record($action, 'account', $account->id);
            $this->clock->advance(new DateInterval('PT1H'));
        }
        $start = new DateTimeImmutable('2026-12-07T08:00:00Z');

        self::assertCount(2, $this->records(new AuditFilter(actorAccount: $anna->id)));
        self::assertCount(2, $this->records(new AuditFilter(action: 'accounts.signed-in')));
        self::assertCount(1, $this->records(new AuditFilter($anna->id, 'accounts.signed-in')));
        $span = $this->records(new AuditFilter(from: $start->add(new DateInterval('PT1H')), until: $start->add(new DateInterval('PT2H'))));
        self::assertSame([$bruno->id], array_map(static fn (AuditRecord $record): ?int => $record->actorAccount, $span));

        $page = $this->trail()->search(new AuditFilter, 2, 2);
        self::assertSame(3, $page->total);
        self::assertCount(1, $page->records);
        self::assertSame('accounts.signed-in', $page->records[0]->action);
        self::assertSame($anna->id, $page->records[0]->actorAccount, 'the oldest comes last');
        self::assertSame(['accounts.signed-in', 'settings.changed'], $this->trail()->actions());
    }

    #[Requirement('NFR-TEN-001')]
    public function test_each_tenant_has_its_own_trail(): void
    {
        $this->trail()->record('settings.changed', 'setting', 'tenant.name');

        self::assertSame([], $this->asTenantB(fn (): array => $this->records()));
    }
}
