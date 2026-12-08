<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Schedule;

use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Audit\AuditRetention;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Schedule\RunScheduledTask;
use App\Platform\Infrastructure\Schedule\ScheduledTasks;
use App\Platform\Infrastructure\Schedule\ScheduleRuns;
use App\Platform\Infrastructure\Schedule\ScheduleStep;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Tenancy\TenantStatus;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Requirement;
use Tests\Support\Schedule\RecordTask;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use UnexpectedValueException;

/** Scheduled tasks of ADR-0036 items 6 and 8: queued when due, recorded, a missed window reported, and the audit retention. */
#[CoversClass(ScheduleStep::class)]
#[CoversClass(ScheduleRuns::class)]
#[CoversClass(ScheduledTasks::class)]
#[CoversClass(RunScheduledTask::class)]
#[CoversClass(AuditRetention::class)]
#[CoversClass(AuditTable::class)]
final class ScheduleTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        RecordTask::$ran = [];
        RecordTask::$fails = false;
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->freezeSecond();
    }

    private function withTestTask(): void
    {
        $this->app->tag([RecordTask::class], ScheduledTasks::TAG);
    }

    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
    }

    private function forward(int $minutes): void
    {
        $this->clock->advance(new DateInterval("PT{$minutes}M"));
        $this->travel($minutes)->minutes();
    }

    /** @return list<array{int, string, string}> tenant, task and outcome of each run, in order */
    private function runs(string $task = 'test.record'): array
    {
        return DB::connection('central')->table(ScheduleRuns::TABLE)->where('task', $task)->orderBy('id')->get()
            ->map(static fn (object $row): array => [(int) $row->tenant_id, (string) $row->task, (string) $row->outcome])->all();
    }

    #[Requirement('NFR-OPS-019')]
    public function test_a_due_task_runs_once_for_each_served_tenant_and_each_run_is_recorded(): void
    {
        $this->withTestTask();
        $this->drain();

        self::assertSame(['tenant-a', 'tenant-b'], RecordTask::$ran);
        self::assertSame([[$this->tenantA->id, 'test.record', 'succeeded'], [$this->tenantB->id, 'test.record', 'succeeded']], $this->runs());
        $run = DB::connection('central')->table(ScheduleRuns::TABLE)->where('task', 'test.record')->first();
        self::assertSame(['2026-12-07 08:00:00', '2026-12-07 08:00:00', '2026-12-07 08:00:00', null], [$run?->queued_at, $run?->started_at, $run?->finished_at, $run?->error]);

        $this->forward(59);
        $this->drain();
        self::assertCount(2, RecordTask::$ran, 'not due before its interval is over');
    }

    #[Requirement('NFR-OPS-019')]
    public function test_a_task_that_missed_several_intervals_runs_once_when_the_drain_comes_back(): void
    {
        $this->withTestTask();
        $this->drain();
        $this->forward(5 * 60);

        $this->drain();
        $this->drain();

        self::assertSame(['tenant-a', 'tenant-b', 'tenant-a', 'tenant-b'], RecordTask::$ran);
    }

    #[Requirement('NFR-OPS-019')]
    public function test_a_failed_run_is_recorded_with_its_error_and_retried(): void
    {
        $this->withTestTask();
        RecordTask::$fails = true;
        $this->drain();

        self::assertSame([[$this->tenantA->id, 'test.record', 'failed'], [$this->tenantB->id, 'test.record', 'failed']], $this->runs());
        self::assertSame('RuntimeException: The digest could not be built.', DB::connection('central')->table(ScheduleRuns::TABLE)->where('task', 'test.record')->value('error'));

        RecordTask::$fails = false;
        $this->forward(1);
        $this->drain();
        self::assertSame([[$this->tenantA->id, 'test.record', 'succeeded'], [$this->tenantB->id, 'test.record', 'succeeded']], $this->runs());
        self::assertNull(DB::connection('central')->table(ScheduleRuns::TABLE)->where('task', 'test.record')->value('error'));
    }

    #[Requirement('NFR-OPS-019')]
    public function test_a_missed_window_is_reported_once_per_window(): void
    {
        $logs = Log::spy();
        // The test task alone: the product's tasks run more often and would miss their own windows here.
        $this->app->instance(ScheduledTasks::class, new ScheduledTasks([$this->app->make(RecordTask::class)]));
        RecordTask::$fails = true;
        $this->app->make(TenantRegistry::class)->changeStatus($this->tenantB, TenantStatus::Suspended, new DateTimeImmutable('2026-12-07T07:00:00Z'));
        $this->drain();

        $this->forward(89);
        $this->drain();
        $logs->shouldNotHaveReceived('critical');

        $this->forward(1);
        $this->drain();
        $this->drain();
        $logs->shouldHaveReceived('critical')->once()->with(
            'The scheduled task test.record of the tenant tenant-a has not succeeded within its window.',
            Mockery::on(fn (array $context): bool => $context === ['tenant' => $this->tenantA->id, 'task' => 'test.record', 'since' => '2026-12-07T08:00:00+00:00']),
        );

        $this->forward(90);
        $this->drain();
        $logs->shouldHaveReceived('critical')->twice();
        self::assertSame(2, DB::connection('central')->table(ScheduleRuns::TABLE)->where('outcome', ScheduleRuns::MISSED)->count());
        self::assertSame(0, DB::connection('central')->table(ScheduleRuns::TABLE)->where('tenant_id', $this->tenantB->id)->count(), 'a suspended tenant has no runs');
    }

    public function test_a_run_of_a_task_that_is_gone_fails(): void
    {
        $runs = $this->app->make(ScheduleRuns::class);
        $run = $runs->queued($this->tenantA->id, 'gone.task');

        try {
            (new RunScheduledTask($run, 'gone.task'))->handle($this->app->make(ScheduledTasks::class), $runs);
            self::fail('The run should fail.');
        } catch (UnexpectedValueException) {
        }

        self::assertSame([[$this->tenantA->id, 'gone.task', 'failed']], $this->runs('gone.task'));
    }

    /** @return iterable<string, array{string|null, int}> */
    public static function retentionSettings(): iterable
    {
        yield 'the default' => [null, 24];
        yield 'a longer period' => ['36', 36];
        yield 'below the minimum' => ['3', 6];
        yield 'not a number' => ['two years', 24];
    }

    #[DataProvider('retentionSettings')]
    #[Requirement('NFR-SEC-038')]
    public function test_the_retention_period_comes_from_the_tenant_setting_and_is_never_below_six_months(?string $setting, int $months): void
    {
        if ($setting !== null) {
            DB::table('settings')->insert(['key' => AuditRetention::SETTING, 'value' => $setting, 'updated_at' => '2026-12-07 08:00:00']);
        }

        self::assertSame($months, $this->app->make(AuditRetention::class)->months());
    }

    #[Requirement('NFR-SEC-038')]
    public function test_the_retention_removes_older_records_once_a_day_and_records_the_removal(): void
    {
        $this->app->make(TenantSettings::class)->put(AuditRetention::SETTING, '12');
        foreach (['2025-11-01T00:00:00Z', '2025-12-06T23:59:59Z', '2025-12-07T08:00:00Z'] as $at) {
            $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable($at)));
            $this->app->forgetInstance(AuditTable::class);
            $this->app->make(AuditTable::class)->record('test.happened', 'test', $at);
        }
        $this->app->instance(Clock::class, $this->clock);
        $this->app->forgetInstance(AuditTable::class);

        $this->drain();

        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 10)->records;
        self::assertSame(['audit.records-removed', 'settings.changed', 'test.happened'], array_map(static fn ($record): string => $record->action, $records));
        self::assertSame(['removed' => 2, 'before' => '2025-12-07T08:00:00+00:00', 'months' => 12], $records[0]->after);
        self::assertSame(['drain', 'system'], [$records[0]->channel->value, $records[0]->actorLabel]);
        self::assertSame('2025-12-07T08:00:00Z', $records[2]->subjectId);
        self::assertSame([[$this->tenantA->id, 'audit.retention', 'succeeded'], [$this->tenantB->id, 'audit.retention', 'succeeded']], $this->runs('audit.retention'));

        $this->drain();
        self::assertCount(3, $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 10)->records, 'nothing to remove, nothing recorded');
    }
}
