<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Export;

use App\Platform\Export\FeedCache;
use App\Platform\Export\FeedSettings;
use App\Platform\Http\FeedOutput;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** How the tenant's calendar feeds are served (ADR-0102 items 7, 10 and 11), on the tenant's settings and cache. */
#[CoversClass(FeedSettings::class)]
#[CoversClass(FeedCache::class)]
#[CoversClass(FeedOutput::class)]
final class FeedServingTest extends TestCase
{
    use TenantDatabases;

    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
    }

    /** @param array<string, string> $headers */
    private function pass(string $method, string $token, array $headers = [], ?Response $answer = null): Response
    {
        $request = Request::create('/feeds/'.$token.'.ics', $method);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        $route = (new Route(['GET', 'HEAD'], 'feeds/{token}.ics', []))->bind($request);
        $request->setRouteResolver(static fn (): Route => $route);

        return $this->app->make(FeedOutput::class)->handle($request, function () use ($answer): Response {
            $this->calls++;

            return $answer ?? response("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n", 200, ['Content-Type' => 'text/calendar']);
        });
    }

    #[Requirement('INT-CAL-009')]
    #[Requirement('INT-CAL-018')]
    #[Requirement('INT-CAL-020')]
    public function test_the_settings_fall_back_to_their_defaults_and_stay_within_their_bounds(): void
    {
        $settings = $this->app->make(FeedSettings::class);
        self::assertSame([15, 60, 6000, [], ['08:00', '22:00']], [$settings->interval(), $settings->tokenLimit(), $settings->tenantLimit(), $settings->defaultTimes(), $settings->timesOf('event')]);

        self::assertTrue($settings->change(1, 0, 1_000_000, ['event' => ['07:30', '23:00']]));
        self::assertSame([5, 1, 100_000, ['event' => ['07:30', '23:00']], ['07:30', '23:00'], ['08:00', '22:00']], [$settings->interval(), $settings->tokenLimit(), $settings->tenantLimit(), $settings->defaultTimes(), $settings->timesOf('event'), $settings->timesOf('rental')]);

        self::assertFalse($settings->change(30, 10, 10, ['event' => ['09:00', '08:00']]));
        self::assertSame(5, $settings->interval(), 'A refused change saves nothing.');
        self::assertTrue($settings->change(2000, 10, 10, []));
        self::assertSame([1440, []], [$settings->interval(), $settings->defaultTimes()]);
    }

    #[Requirement('INT-CAL-018')]
    public function test_a_feed_is_computed_once_per_interval_and_can_be_forgotten(): void
    {
        $cache = $this->app->make(FeedCache::class);
        $count = 0;
        $compute = static function () use (&$count): string {
            $count++;

            return 'calendar '.$count;
        };
        self::assertSame('calendar 1', $cache->remember(7, $compute));
        self::assertSame('calendar 1', $cache->remember(7, $compute));
        self::assertSame('calendar 2', $cache->remember(8, $compute), 'Each feed has its own entry.');

        $this->travel(16)->minutes();
        self::assertSame('calendar 3', $cache->remember(7, $compute));
        $cache->forget(7);
        self::assertSame('calendar 4', $cache->remember(7, $compute));
    }

    #[Requirement('INT-CAL-018')]
    #[Requirement('NFR-SEC-035')]
    public function test_only_reads_pass_and_an_answer_carries_its_validator_and_lifetime(): void
    {
        foreach (['POST', 'PUT', 'DELETE', 'OPTIONS'] as $method) {
            $refused = $this->pass($method, 'pt_a');
            self::assertSame([405, 'GET, HEAD'], [$refused->getStatusCode(), $refused->headers->get('Allow')]);
        }
        self::assertSame(0, $this->calls);

        $answer = $this->pass('GET', 'pt_a');
        $tag = (string) $answer->headers->get('ETag');
        self::assertSame('"'.hash('sha256', (string) $answer->getContent()).'"', $tag);
        self::assertSame('max-age=900, private', $answer->headers->get('Cache-Control'));
        self::assertSame(304, $this->pass('GET', 'pt_a', ['If-None-Match' => $tag])->getStatusCode());
        self::assertSame(200, $this->pass('HEAD', 'pt_a', ['If-None-Match' => '"other"'])->getStatusCode());

        $missing = $this->pass('GET', 'pt_b', answer: response('', 404));
        self::assertSame([404, 'no-store, private', null], [$missing->getStatusCode(), $missing->headers->get('Cache-Control'), $missing->headers->get('ETag')]);
    }

    #[Requirement('INT-CAL-020')]
    #[Requirement('NFR-SEC-035')]
    #[Requirement('NFR-TEN-006')]
    public function test_each_feed_and_the_tenant_have_a_budget_an_hour(): void
    {
        self::assertTrue($this->app->make(FeedSettings::class)->change(15, 3, 5, []));
        foreach (range(1, 3) as $ignored) {
            self::assertSame(200, $this->pass('GET', 'pt_a')->getStatusCode());
        }
        $refused = $this->pass('GET', 'pt_a');
        self::assertSame([429, 'no-store, private'], [$refused->getStatusCode(), $refused->headers->get('Cache-Control')]);
        self::assertGreaterThanOrEqual(1, (int) $refused->headers->get('Retry-After'));
        self::assertSame([200, 200], [$this->pass('GET', 'pt_b')->getStatusCode(), $this->pass('GET', 'pt_c')->getStatusCode()]);
        self::assertSame(429, $this->pass('GET', 'pt_d')->getStatusCode(), 'The tenant spent its budget.');
        self::assertSame(5, $this->calls);

        $this->travel(61)->minutes();
        self::assertSame(200, $this->pass('GET', 'pt_a')->getStatusCode());
    }
}
