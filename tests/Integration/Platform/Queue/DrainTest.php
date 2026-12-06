<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Queue;

use App\Platform\Infrastructure\Queue\DeadLettersCommand;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Queue\DrainAddress;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Infrastructure\Queue\DrainCommand;
use App\Platform\Infrastructure\Queue\DrainOutcome;
use App\Platform\Infrastructure\Queue\JobAttempts;
use App\Platform\Infrastructure\Queue\TenantDatabaseQueue;
use App\Platform\Infrastructure\Queue\TenantQueueConnector;
use App\Platform\Infrastructure\Schedule\ScheduledTasks;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Jobs\AlwaysFails;
use Tests\Support\Jobs\RecordOrder;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The drain of ADR-0020 as ADR-0036 builds it: queues per tenant, fairness, attempts, dead letters. */
#[CoversClass(Drain::class)]
#[CoversClass(DrainOutcome::class)]
#[CoversClass(TenantDatabaseQueue::class)]
#[CoversClass(TenantQueueConnector::class)]
#[CoversClass(JobAttempts::class)]
#[CoversClass(DrainCommand::class)]
#[CoversClass(DeadLettersCommand::class)]
#[CoversClass(DrainAfterResponse::class)]
#[CoversClass(DrainAddress::class)]
final class DrainTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        RecordOrder::$ran = [];
        AlwaysFails::$tries = 0;
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->freezeSecond();
        // These tests are about the queue; the scheduled tasks have tests of their own.
        $this->app->instance(ScheduledTasks::class, new ScheduledTasks([]));
    }

    private function drain(int $budget = Drain::BUDGET_SECONDS): DrainOutcome
    {
        return $this->app->make(Drain::class)->run($budget);
    }

    /** @param list<RecordOrder> $jobs */
    private function queueAsB(array $jobs): void
    {
        $this->asTenantB(static function () use ($jobs): void {
            foreach ($jobs as $job) {
                dispatch($job)->onConnection('database');
            }
        });
    }

    /** @return list<string> */
    private function queueNames(): array
    {
        return DB::connection('central')->table('jobs')->orderBy('id')->pluck('queue')->all();
    }

    #[Requirement('NFR-OPS-006')]
    public function test_each_tenant_and_kind_has_its_own_queue(): void
    {
        dispatch(new RecordOrder('a'))->onConnection('database');
        dispatch(new RecordOrder('a-bulk'))->onConnection('database')->onQueue('bulk');
        dispatch(new RecordOrder('named'))->onConnection('database')->onQueue('special');
        $this->queueAsB([new RecordOrder('b')]);
        $this->app->make(Tenancy::class)->set(null);
        dispatch(new RecordOrder('none'))->onConnection('database');

        $a = $this->tenantA->id;
        $b = $this->tenantB->id;
        self::assertSame(["t{$a}", "t{$a}-bulk", 'special', "t{$b}", 'platform'], $this->queueNames());
    }

    #[Requirement('NFR-OPS-006')]
    public function test_a_burst_of_one_tenant_does_not_delay_another_tenants_job_and_each_keeps_its_order(): void
    {
        foreach (range(1, 4) as $n) {
            dispatch(new RecordOrder("a{$n}"))->onConnection('database');
        }
        $this->queueAsB([new RecordOrder('b1'), new RecordOrder('b2')]);

        $outcome = $this->drain();

        self::assertEquals(new DrainOutcome(true, 6), $outcome);
        self::assertSame(['tenant-a:a1', 'tenant-b:b1', 'tenant-a:a2', 'tenant-b:b2', 'tenant-a:a3', 'tenant-a:a4'], RecordOrder::$ran);
        self::assertSame([], $this->queueNames());
        self::assertSame($this->tenantA->id, $this->app->make(CurrentTenant::class)->find()?->id, 'the tenant set before is set again');
    }

    #[Requirement('NFR-OPS-006')]
    public function test_bulk_work_takes_at_most_a_third_of_the_budget_while_interactive_work_waits(): void
    {
        foreach (range(1, 3) as $n) {
            dispatch(new RecordOrder("bulk{$n}", 10))->onConnection('database')->onQueue('bulk');
        }
        $this->queueAsB([new RecordOrder('b1'), new RecordOrder('b2'), new RecordOrder('b3')]);

        $this->drain(30);

        self::assertSame(['tenant-b:b1', 'tenant-a:bulk1', 'tenant-b:b2', 'tenant-b:b3', 'tenant-a:bulk2', 'tenant-a:bulk3'], RecordOrder::$ran);
    }

    #[Requirement('NFR-OPS-006')]
    public function test_the_drain_stops_when_its_budget_is_spent_and_leaves_the_rest_queued(): void
    {
        foreach (range(1, 5) as $n) {
            dispatch(new RecordOrder("a{$n}", 10))->onConnection('database');
        }

        self::assertSame(3, $this->drain(25)->jobs);
        self::assertCount(2, $this->queueNames());
        self::assertSame(2, $this->drain(25)->jobs);
    }

    public function test_only_one_drain_runs_at_a_time(): void
    {
        dispatch(new RecordOrder('a1'))->onConnection('database');
        $other = DB::connection('migration');
        self::assertSame(1, (int) $other->selectOne('SELECT GET_LOCK(?, 0) AS held', [Drain::LOCK])->held);

        try {
            self::assertEquals(new DrainOutcome(false, 0), $this->drain());
            Artisan::call('platform:drain');
            self::assertStringContainsString('Another drain is running', Artisan::output());
            self::assertSame([], RecordOrder::$ran);
        } finally {
            $other->select('SELECT RELEASE_LOCK(?)', [Drain::LOCK]);
        }

        Artisan::call('platform:drain', ['--budget' => 5]);
        self::assertStringContainsString('Drained: 1 job(s) taken.', Artisan::output());
        self::assertSame(['tenant-a:a1'], RecordOrder::$ran);
    }

    #[Requirement('NFR-OPS-003')]
    #[Requirement('NFR-OPS-005')]
    public function test_a_failing_job_is_retried_with_growing_delays_and_then_becomes_a_dead_letter_that_can_be_replayed(): void
    {
        dispatch(new AlwaysFails)->onConnection('database');
        $delays = [];
        foreach (range(1, Drain::TRIES) as $attempt) {
            $this->drain();
            self::assertSame($attempt, AlwaysFails::$tries);
            if ($attempt < Drain::TRIES) {
                $wait = (int) DB::connection('central')->table('jobs')->value('available_at') - now()->getTimestamp();
                $delays[] = $wait;
                $this->travel($wait - 1)->seconds();
                $this->drain();
                self::assertSame($attempt, AlwaysFails::$tries, 'the job waits until its delay is over');
                $this->travel(1)->seconds();
            }
        }

        self::assertSame([60, 300, 900, 3600], $delays);
        self::assertSame([], $this->queueNames());
        $attempts = DB::connection('central')->table('platform_job_attempts')->orderBy('id')->get();
        self::assertCount(Drain::TRIES, $attempts);
        self::assertSame([$this->tenantA->id, AlwaysFails::class, 1, 'RuntimeException', 'The mail server did not answer (attempt 1).'], [$attempts[0]->tenant_id, $attempts[0]->job, $attempts[0]->attempt, $attempts[0]->error_class, $attempts[0]->error_message]);
        self::assertSame(Drain::TRIES, $attempts[4]->attempt);
        $uuid = (string) DB::connection('central')->table('failed_jobs')->value('uuid');
        self::assertSame($attempts[0]->job_uuid, $uuid);

        Artisan::call('platform:dead-letters');
        $listing = Artisan::output();
        foreach ([$uuid, (string) $this->tenantA->id, AlwaysFails::class, ' 5 ', 'The mail server did not answer (attempt 5).'] as $expected) {
            self::assertStringContainsString($expected, $listing);
        }

        self::assertSame(1, Artisan::call('platform:dead-letters', ['--replay' => 'no-such-letter']));
        self::assertSame(0, Artisan::call('platform:dead-letters', ['--replay' => $uuid]));
        self::assertSame(["t{$this->tenantA->id}"], $this->queueNames());
        self::assertSame(0, DB::connection('central')->table('failed_jobs')->count());
        Artisan::call('platform:dead-letters');
        self::assertStringContainsString('No dead letters.', Artisan::output());
    }

    public function test_a_request_that_queued_work_drains_after_its_response_once(): void
    {
        $afterResponse = $this->app->make(DrainAfterResponse::class);
        $afterResponse->terminate(Request::create('/'), new Response);
        dispatch(new RecordOrder('a1'))->onConnection('database');
        dispatch(new RecordOrder('sync'))->onConnection('sync');
        self::assertSame(['tenant-a:sync'], RecordOrder::$ran);

        $afterResponse->terminate(Request::create('/'), new Response);
        dispatch(new RecordOrder('a2'))->onConnection('sync');
        $afterResponse->terminate(Request::create('/'), new Response);

        self::assertSame(['tenant-a:sync', 'tenant-a:a1', 'tenant-a:a2'], RecordOrder::$ran);
    }

    public function test_the_drain_address_is_signed_by_the_application_key(): void
    {
        $address = new DrainAddress('base64:one');

        self::assertMatchesRegularExpression('#^/_drain/[0-9a-f]{40}$#', $address->path());
        self::assertTrue($address->accepts($address->signature()));
        self::assertFalse($address->accepts(new DrainAddress('base64:two')->signature()));
        self::assertFalse(new DrainAddress('')->accepts(new DrainAddress('')->signature()), 'without a key nothing is accepted');

        Artisan::call('platform:drain', ['--address' => true]);
        self::assertSame($this->app->make(DrainAddress::class)->path()."\n", Artisan::output());
    }
}
