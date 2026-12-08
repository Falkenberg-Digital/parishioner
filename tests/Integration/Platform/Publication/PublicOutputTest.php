<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Publication;

use App\Platform\Http\PublicOutput;
use App\Platform\Publication\PublicAccess;
use App\Platform\Publication\PublicationVersion;
use App\Platform\Publication\PublicIdentifiers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The platform side of public output (ADR-0100 items 1, 3 and 8 to 10), on the tenant's database and cache. */
#[CoversClass(PublicOutput::class)]
#[CoversClass(PublicAccess::class)]
#[CoversClass(PublicationVersion::class)]
#[CoversClass(PublicIdentifiers::class)]
final class PublicOutputTest extends TestCase
{
    use TenantDatabases;

    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'database']);
    }

    /** @param array<string, string> $headers */
    private function request(string $method, string $path, array $headers = [], string $ip = '10.0.0.1'): Request
    {
        $request = Request::create($path, $method, server: ['REMOTE_ADDR' => $ip]);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }

    private function pass(Request $request, ?Response $answer = null): Response
    {
        return $this->app->make(PublicOutput::class)->handle($request, function () use ($answer): Response {
            $this->calls++;

            return $answer ?? response()->json(['data' => ['call' => $this->calls]]);
        });
    }

    #[Requirement('INT-WEB-001')]
    #[Requirement('INT-WEB-013')]
    #[Requirement('INT-WEB-018')]
    public function test_only_reads_from_allowed_origins_pass_and_a_preflight_is_answered(): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $refused = $this->pass($this->request($method, '/public/v1/areas'));
            self::assertSame([405, PublicOutput::METHODS, '{"error":"method_not_allowed"}'], [$refused->getStatusCode(), $refused->headers->get('Allow'), $refused->getContent()]);
        }
        self::assertNull($this->app->make(PublicAccess::class)->change(['https://www.pfarrei.ch'], 120, 3000));
        self::assertSame(403, $this->pass($this->request('GET', '/public/v1/areas', ['Origin' => 'https://evil.example']))->getStatusCode());
        $preflight = $this->pass($this->request('OPTIONS', '/public/v1/areas', ['Origin' => 'https://WWW.pfarrei.ch']));
        self::assertSame([204, 'https://WWW.pfarrei.ch', 'Origin', '600'], [$preflight->getStatusCode(), $preflight->headers->get('Access-Control-Allow-Origin'), $preflight->headers->get('Vary'), $preflight->headers->get('Access-Control-Max-Age')]);
        self::assertSame(0, $this->calls);
        $read = $this->pass($this->request('GET', '/public/v1/areas'));
        self::assertSame([200, null], [$read->getStatusCode(), $read->headers->get('Access-Control-Allow-Origin')]);
    }

    #[Requirement('INT-WEB-005')]
    #[Requirement('NFR-PERF-016')]
    public function test_a_json_answer_is_kept_until_the_version_rises_and_carries_its_validator(): void
    {
        $version = $this->app->make(PublicationVersion::class);
        self::assertSame(0, $version->current());
        $first = $this->pass($this->request('GET', '/public/v1/areas?x=1'));
        $again = $this->pass($this->request('GET', '/public/v1/areas?x=1'));
        self::assertSame([1, $first->getContent()], [$this->calls, $again->getContent()]);
        self::assertSame('max-age=30, public', $again->headers->get('Cache-Control'));
        $tag = (string) $first->headers->get('ETag');
        self::assertSame('"'.hash('sha256', (string) $first->getContent()).'"', $tag);
        self::assertSame(304, $this->pass($this->request('GET', '/public/v1/areas?x=1', ['If-None-Match' => $tag]))->getStatusCode());
        $this->pass($this->request('GET', '/public/v1/areas?x=2'));
        self::assertSame(2, $this->calls, 'Another query is another answer.');

        $version->raise();
        $version->raise();
        self::assertSame(2, $version->current());
        $this->pass($this->request('GET', '/public/v1/areas?x=1'));
        self::assertSame(3, $this->calls);

        // A file is not kept, nor is a refusal; a missing record answers the same as any other.
        $this->pass($this->request('GET', '/public/v1/file'), response('bytes', 200, ['Content-Type' => 'image/png']));
        $this->pass($this->request('GET', '/public/v1/file'), response('bytes', 200, ['Content-Type' => 'image/png']));
        self::assertSame(5, $this->calls);
        $missing = $this->pass($this->request('GET', '/public/v1/gone'), response('<html>trace</html>', 404));
        self::assertSame([404, '{"error":"not_found"}', null], [$missing->getStatusCode(), $missing->getContent(), $missing->headers->get('ETag')]);
    }

    #[Requirement('INT-WEB-012')]
    #[Requirement('NFR-SEC-035')]
    #[Requirement('NFR-TEN-006')]
    public function test_each_client_and_the_tenant_have_a_budget_a_minute(): void
    {
        $access = $this->app->make(PublicAccess::class);
        self::assertNull($access->change([], 10, 15));
        foreach (range(1, 10) as $ignored) {
            self::assertSame(200, $this->pass($this->request('GET', '/public/v1/home'))->getStatusCode());
        }
        $refused = $this->pass($this->request('GET', '/public/v1/home'));
        self::assertSame([429, '{"error":"too_many_requests"}'], [$refused->getStatusCode(), $refused->getContent()]);
        self::assertGreaterThanOrEqual(1, (int) $refused->headers->get('Retry-After'));
        foreach (range(1, 5) as $ignored) {
            self::assertSame(200, $this->pass($this->request('GET', '/public/v1/home', ip: '10.0.0.2'))->getStatusCode());
        }
        self::assertSame(429, $this->pass($this->request('GET', '/public/v1/home', ip: '10.0.0.3'))->getStatusCode(), 'The tenant spent its budget.');
    }

    #[Requirement('INT-WEB-013')]
    #[Requirement('NFR-TEN-006')]
    public function test_the_access_settings_are_bounded_and_normalised(): void
    {
        $access = $this->app->make(PublicAccess::class);
        self::assertSame([[], PublicAccess::CLIENT_DEFAULT, PublicAccess::TENANT_DEFAULT], [$access->origins(), $access->clientLimit(), $access->tenantLimit()]);
        self::assertSame('ftp://x.ch', $access->change(['https://a.ch', 'FTP://x.ch'], 50, 50));
        self::assertSame([], $access->origins(), 'A refused change keeps nothing.');
        self::assertNull($access->change([' HTTPS://A.ch ', 'https://a.ch', '', 'http://localhost:8080'], 1, 1_000_000));
        self::assertSame([['https://a.ch', 'http://localhost:8080'], PublicAccess::LIMIT_MIN, PublicAccess::LIMIT_MAX], [$access->origins(), $access->clientLimit(), $access->tenantLimit()]);
        self::assertTrue($access->allows('HTTPS://A.CH'));
        self::assertFalse($access->allows('https://b.ch'));
        self::assertNull($access->change(array_map(static fn (int $n): string => "https://s{$n}.ch", range(1, PublicAccess::ORIGINS + 5)), 100, 100));
        self::assertCount(PublicAccess::ORIGINS, $access->origins());
        foreach (['https://a.ch/', 'https://a.ch?x', 'https://a.ch#x', 'https://u@a.ch', 'https://', 'a.ch'] as $refused) {
            self::assertNull(PublicAccess::origin($refused), $refused);
        }
        self::assertSame('http://a.ch:81', PublicAccess::origin('http://a.ch:81'));
        DB::table('settings')->where('key', 'public.limit_client')->update(['value' => 'many']);
        self::assertSame(PublicAccess::CLIENT_DEFAULT, $access->clientLimit());
    }

    #[Requirement('INT-WEB-009')]
    public function test_public_identifiers_are_made_once_per_record_and_kind(): void
    {
        $ids = $this->app->make(PublicIdentifiers::class);
        $made = $ids->many('post', [3, 1, 3]);
        $keys = array_keys($made);
        sort($keys);
        self::assertSame([1, 3], $keys);
        self::assertEquals($made, $ids->many('post', [1, 3]));
        self::assertSame($made[1], $ids->of('post', 1));
        self::assertSame(1, $ids->record('post', $made[1]));
        self::assertNull($ids->record('booking', $made[1]));
        self::assertNull($ids->record('post', 'short'));
        self::assertSame(2, DB::table('public_identifiers')->count());
        self::assertSame([], $ids->many('post', []));
    }
}
