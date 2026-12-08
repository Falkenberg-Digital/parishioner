<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Publication;

use App\Platform\Publication\NotifyWebsite;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Publication\SendWebsiteNotice;
use App\Platform\Publication\WebsiteDeliveries;
use App\Platform\Publication\WebsiteDelivery;
use App\Platform\Publication\WebsiteEndpoint;
use App\Platform\Publication\WebsiteNotices;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Change notifications to the website on the platform (ADR-0100 item 12), on the tenant's database. */
#[CoversClass(WebsiteEndpoint::class)]
#[CoversClass(WebsiteDeliveries::class)]
#[CoversClass(WebsiteDelivery::class)]
#[CoversClass(WebsiteNotices::class)]
#[CoversClass(NotifyWebsite::class)]
#[CoversClass(SendWebsiteNotice::class)]
#[CoversClass(PublicIdentifiers::class)]
final class WebsiteNoticesTest extends TestCase
{
    use TenantDatabases;

    private const string HOOK = 'https://www.pfarrei.ch/hook';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
    }

    private function endpoint(): WebsiteEndpoint
    {
        return $this->app->make(WebsiteEndpoint::class);
    }

    private function deliveries(): WebsiteDeliveries
    {
        return $this->app->make(WebsiteDeliveries::class);
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    public function test_the_endpoint_takes_an_https_address_and_keeps_one_encrypted_key(): void
    {
        $endpoint = $this->endpoint();
        self::assertSame([null, null, null, false], [$endpoint->address(), $endpoint->key(), $endpoint->keyCreatedAt(), $endpoint->ready()]);
        foreach (['http://a.ch', 'https://u:p@a.ch', 'https://a.ch/#x', 'https://', 'https://a.ch/'.str_repeat('x', WebsiteEndpoint::ADDRESS_LENGTH)] as $refused) {
            self::assertFalse($endpoint->setAddress($refused), $refused);
        }
        self::assertTrue($endpoint->setAddress(' '.self::HOOK.' '));
        self::assertSame(self::HOOK, $endpoint->address());
        self::assertFalse($endpoint->ready());
        $key = $endpoint->newKey(7);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        self::assertSame([$key, true], [$endpoint->key(), $endpoint->ready()]);
        self::assertSame('2027-03-01 08:00:00', $endpoint->keyCreatedAt());
        $sealed = DB::table('website_keys')->value('sealed');
        self::assertIsString($sealed);
        self::assertStringNotContainsString($key, $sealed);
        self::assertEquals(7, DB::table('website_keys')->value('created_by'));
        self::assertNotSame($key, $endpoint->newKey(null));
        self::assertSame(1, DB::table('website_keys')->count());
        self::assertTrue($endpoint->setAddress(null));
        self::assertSame([null, false], [$endpoint->address(), $endpoint->ready()]);
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-019')]
    public function test_the_last_notification_of_a_record_keeps_its_state_attempts_and_reason(): void
    {
        $deliveries = $this->deliveries();
        self::assertNull($deliveries->of('post', 1));
        self::assertSame([], $deliveries->many('post', []));
        $deliveries->queued('post', 1);
        self::assertEquals(new WebsiteDelivery(WebsiteDeliveries::PENDING, 0, null, null, null), $deliveries->of('post', 1));
        $deliveries->failed('post', 1, str_repeat('x', 200));
        $failed = $deliveries->of('post', 1);
        self::assertSame([WebsiteDeliveries::FAILED, 1, 120, '2027-03-01T08:00:00+00:00'], [$failed?->state, $failed?->attempts, mb_strlen((string) $failed?->reason), $failed?->attemptedAt?->format(DATE_ATOM)]);
        $this->clock->advance(new DateInterval('PT5M'));
        $deliveries->delivered('post', 1);
        $done = $deliveries->of('post', 1);
        self::assertSame([WebsiteDeliveries::DELIVERED, 2, null, '2027-03-01T08:05:00+00:00'], [$done?->state, $done?->attempts, $done?->reason, $done?->deliveredAt?->format(DATE_ATOM)]);
        $deliveries->gaveUp('post', 1);
        self::assertSame(WebsiteDeliveries::GIVEN_UP, $deliveries->of('post', 1)?->state);
        $deliveries->queued('post', 1);
        self::assertSame([WebsiteDeliveries::PENDING, 0], [$deliveries->of('post', 1)?->state, $deliveries->of('post', 1)?->attempts], 'A new change starts again.');
        self::assertNull($deliveries->of('booking', 1));
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    public function test_a_notification_is_queued_only_when_the_website_can_receive_it_and_may_know_the_record(): void
    {
        $notices = $this->app->make(WebsiteNotices::class);
        $notices->changed('post', 1, true);
        self::assertSame(0, DB::table('outbox')->count(), 'No address and key, no notification.');
        $this->endpoint()->setAddress(self::HOOK);
        $this->endpoint()->newKey(null);
        $notices->changed('post', 2, false);
        self::assertSame(0, DB::table('outbox')->count(), 'A record the website never saw is not announced when it is not published.');
        $ids = $this->app->make(PublicIdentifiers::class);
        self::assertFalse($ids->issued('post', 2));
        $ids->of('post', 2);
        self::assertTrue($ids->issued('post', 2));
        $notices->changed('post', 2, false);
        $notices->changed('booking', 3, true);
        $messages = DB::table('outbox')->orderBy('id')->get(['handler', 'payload'])->all();
        self::assertCount(2, $messages);
        self::assertSame(NotifyWebsite::class, $messages[0]->handler);
        self::assertSame(['kind' => 'booking', 'record' => 3, 'changedAt' => '2027-03-01T08:00:00+00:00'], json_decode(is_string($messages[1]->payload) ? $messages[1]->payload : '', true));
        self::assertSame(WebsiteDeliveries::PENDING, $this->deliveries()->of('booking', 3)?->state);
    }

    #[Requirement('FR-PUB-060')]
    public function test_the_outbox_handler_queues_the_job_of_one_record(): void
    {
        Bus::fake();
        $handler = $this->app->make(NotifyWebsite::class);
        $handler->handle('k1', ['kind' => 'post', 'record' => 4, 'changedAt' => '2027-03-01T08:00:00+00:00']);
        $handler->handle('k2', ['kind' => 'post']);
        $handler->handle('k3', ['record' => 4]);
        Bus::assertDispatchedTimes(SendWebsiteNotice::class, 1);
        Bus::assertDispatched(SendWebsiteNotice::class, static fn (SendWebsiteNotice $job): bool => [$job->kind, $job->record, $job->changedAt] === ['post', 4, '2027-03-01T08:00:00+00:00']);
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    #[Requirement('INT-WEB-019')]
    public function test_the_job_signs_the_body_records_each_attempt_and_gives_up_in_the_end(): void
    {
        $job = new SendWebsiteNotice('post', 5, '2027-03-01T08:00:00+00:00');
        self::assertSame([8, SendWebsiteNotice::DELAYS], [$job->tries, $job->backoff()]);
        self::assertCount($job->tries - 1, $job->backoff());
        self::assertGreaterThan(20 * 3600, array_sum(SendWebsiteNotice::DELAYS));
        Http::fake([self::HOOK => Http::sequence()->push('', 500)->pushResponse(Http::response('', 302, ['Location' => 'https://elsewhere.example']))->push('', 204)]);
        $this->app->call([$job, 'handle']);
        Http::assertNothingSent();

        $this->endpoint()->setAddress(self::HOOK);
        $key = $this->endpoint()->newKey(null);
        $this->deliveries()->queued('post', 5);
        foreach (['HTTP 500', 'HTTP 302'] as $reason) {
            try {
                $this->app->call([$job, 'handle']);
                self::fail('A refused notification is thrown, so that the queue tries again.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString($reason, $error->getMessage());
            }
            self::assertSame([WebsiteDeliveries::FAILED, $reason], [$this->deliveries()->of('post', 5)?->state, $this->deliveries()->of('post', 5)?->reason]);
        }
        $this->app->call([$job, 'handle']);
        self::assertSame([WebsiteDeliveries::DELIVERED, 3], [$this->deliveries()->of('post', 5)?->state, $this->deliveries()->of('post', 5)?->attempts]);
        $public = $this->app->make(PublicIdentifiers::class)->of('post', 5);
        Http::assertSent(static function (SentRequest $request) use ($key, $public): bool {
            return $request->body() === '{"kind":"post","id":"'.$public.'","changedAt":"2027-03-01T08:00:00+00:00"}'
                && $request->header(SendWebsiteNotice::SIGNATURE) === ['sha256='.hash_hmac('sha256', $request->body(), $key)]
                && $request->hasHeader('Content-Type', 'application/json');
        });
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-019')]
    public function test_a_connection_that_fails_is_recorded_and_the_last_failure_gives_up(): void
    {
        $this->endpoint()->setAddress(self::HOOK);
        $this->endpoint()->newKey(null);
        $this->deliveries()->queued('post', 5);
        $job = new SendWebsiteNotice('post', 5, '2027-03-01T08:00:00+00:00');
        Http::fake(static fn () => throw new ConnectionException('refused'));
        try {
            $this->app->call([$job, 'handle']);
            self::fail('A connection that fails is thrown too.');
        } catch (RuntimeException) {
            self::assertSame('connection_failed', $this->deliveries()->of('post', 5)?->reason);
        }
        $job->failed(new RuntimeException('last'));
        self::assertSame(WebsiteDeliveries::GIVEN_UP, $this->deliveries()->of('post', 5)->state);
    }
}
