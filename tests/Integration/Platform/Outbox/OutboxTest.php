<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Outbox;

use App\Platform\Infrastructure\Outbox\DeliverMessage;
use App\Platform\Infrastructure\Outbox\OutboxRelay;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Infrastructure\Outbox\ProcessedMessages;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Outbox\Outbox;
use App\Platform\Tenancy\TenantStatus;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\Support\Jobs\RecordOrder;
use Tests\Support\Outbox\RecordMessage;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use UnexpectedValueException;

/** The outbox of ADR-0036 items 4 and 5: written with the change, relayed by the drain, handled once per key. */
#[CoversClass(OutboxTable::class)]
#[CoversClass(OutboxRelay::class)]
#[CoversClass(DeliverMessage::class)]
#[CoversClass(ProcessedMessages::class)]
final class OutboxTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        RecordMessage::$handled = [];
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z')));
        $this->freezeSecond();
    }

    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
    }

    #[Requirement('NFR-OPS-007')]
    public function test_a_message_added_with_a_change_is_relayed_to_the_tenants_queue_and_handled_with_its_tenant(): void
    {
        DB::transaction(fn () => $this->app->make(Outbox::class)->add('parish.renamed:1:1', RecordMessage::class, ['name' => 'Zürich']));
        $this->asTenantB(fn () => $this->app->make(Outbox::class)->add('parish.renamed:1:1', RecordMessage::class, ['name' => 'Baden']));

        $this->drain();

        self::assertSame([
            ['parish.renamed:1:1', ['name' => 'Zürich'], 'parishioner_test_a'],
            ['parish.renamed:1:1', ['name' => 'Baden'], 'parishioner_test_b'],
        ], RecordMessage::$handled);
        self::assertSame(0, DB::table(OutboxTable::TABLE)->whereNull('relayed_at')->count());
        self::assertSame('2026-12-07 08:00:00', DB::table(OutboxTable::TABLE)->value('relayed_at'));
        self::assertSame(0, DB::connection('central')->table('jobs')->count());
    }

    #[Requirement('NFR-OPS-007')]
    public function test_a_rolled_back_change_leaves_no_message(): void
    {
        try {
            DB::transaction(function (): void {
                $this->app->make(Outbox::class)->add('parish.renamed:1:1', RecordMessage::class, []);

                throw new RuntimeException('the change failed');
            });
        } catch (RuntimeException) {
        }

        $this->drain();

        self::assertSame(0, DB::table(OutboxTable::TABLE)->count());
        self::assertSame([], RecordMessage::$handled);
    }

    #[Requirement('NFR-OPS-004')]
    #[Requirement('NFR-OPS-007')]
    public function test_a_message_relayed_twice_is_handled_once_and_the_repetition_is_counted(): void
    {
        $this->app->make(Outbox::class)->add('news.published:7', RecordMessage::class, ['id' => 7]);
        $this->drain();
        // A crash between queuing and marking leaves the message unrelayed: the next drain queues it again.
        DB::table(OutboxTable::TABLE)->update(['relayed_at' => null]);
        $this->drain();

        self::assertCount(1, RecordMessage::$handled);
        $processed = DB::table(ProcessedMessages::TABLE)->sole();
        self::assertSame(['news.published:7', RecordMessage::class, 1, '2026-12-07 08:00:00'], [$processed->message_key, $processed->handler, $processed->repeats, $processed->last_repeated_at]);
    }

    #[Requirement('NFR-OPS-004')]
    public function test_a_key_is_added_once(): void
    {
        $outbox = $this->app->make(Outbox::class);
        $outbox->add('news.published:7', RecordMessage::class, []);

        $this->expectException(QueryException::class);
        $outbox->add('news.published:7', RecordMessage::class, []);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function refusedMessages(): iterable
    {
        yield 'a handler that is no message handler' => [RecordOrder::class, []];
        yield 'a payload that is no JSON' => [RecordMessage::class, ['text' => "\xB1"]];
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('refusedMessages')]
    public function test_a_message_that_cannot_be_delivered_is_refused_when_it_is_added(string $handler, array $payload): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->app->make(Outbox::class)->add('news.published:7', $handler, $payload);
    }

    public function test_a_message_whose_handler_is_gone_fails_its_job(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new DeliverMessage('news.published:7', stdClass::class, []))->handle($this->app, $this->app->make(ProcessedMessages::class));
    }

    #[Requirement('NFR-OPS-007')]
    public function test_a_request_that_added_a_message_drains_after_its_response(): void
    {
        $this->app->make(Outbox::class)->add('news.published:7', RecordMessage::class, []);

        $this->app->make(DrainAfterResponse::class)->terminate(Request::create('/'), new Response);

        self::assertCount(1, RecordMessage::$handled);
    }

    public function test_messages_of_a_tenant_that_is_not_served_wait_and_a_failing_tenant_holds_up_no_other(): void
    {
        Exceptions::fake();
        $registry = $this->app->make(TenantRegistry::class);
        $registry->changeStatus($this->tenantA, TenantStatus::Suspended, new DateTimeImmutable('2026-12-07T07:00:00Z'));
        $registry->register('tenant-gone', 'parishioner_test_gone', 'tenant_a', 'none', ['tenant-gone.localhost'], new DateTimeImmutable('2026-12-07T07:00:00Z'));
        DB::table(OutboxTable::TABLE)->insert(['message_key' => 'a:1', 'handler' => RecordMessage::class, 'payload' => '{}', 'created_at' => '2026-12-07 07:00:00']);
        $this->asTenantB(fn () => $this->app->make(Outbox::class)->add('b:1', RecordMessage::class, []));

        $this->drain();

        self::assertSame([['b:1', [], 'parishioner_test_b']], RecordMessage::$handled);
        self::assertSame(1, DB::table(OutboxTable::TABLE)->whereNull('relayed_at')->count());
        Exceptions::assertReported(QueryException::class);
    }
}
