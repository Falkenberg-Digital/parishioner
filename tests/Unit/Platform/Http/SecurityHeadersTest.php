<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Http;

use App\Adapters\Http\HttpServiceProvider;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Communication\Infrastructure\CommunicationServiceProvider;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Modules\Registration\Infrastructure\RegistrationServiceProvider;
use App\Modules\Scheduling\Infrastructure\SchedulingServiceProvider;
use App\Platform\Http\SecurityHeaders;
use App\Platform\PlatformServiceProvider;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Requirement;
use Tests\TestCase;

#[CoversClass(SecurityHeaders::class)]
#[Requirement('NFR-SEC-024')]
#[UsesClass(AccountsServiceProvider::class)]
#[UsesClass(PeopleServiceProvider::class)]
#[UsesClass(RegistrationServiceProvider::class)]
#[UsesClass(ListsServiceProvider::class)]
#[UsesClass(CommunicationServiceProvider::class)]
#[UsesClass(SchedulingServiceProvider::class)]
#[UsesClass(PlatformServiceProvider::class)]
#[UsesClass(HttpServiceProvider::class)]
#[UsesClass(MetricsServiceProvider::class)]
final class SecurityHeadersTest extends TestCase
{
    private string $hot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hot = tempnam(sys_get_temp_dir(), 'hot');
        unlink($this->hot);
    }

    protected function tearDown(): void
    {
        if (is_file($this->hot)) {
            unlink($this->hot);
        }
        parent::tearDown();
    }

    private function middleware(): SecurityHeaders
    {
        return new SecurityHeaders((new Vite)->useHotFile($this->hot));
    }

    private function handle(string $url = 'http://tenant-a.localhost/'): Response
    {
        return $this->middleware()->handle(Request::create($url), fn (): Response => new Response('ok'));
    }

    public function test_the_policy_allows_only_the_own_origin(): void
    {
        self::assertSame(
            "default-src 'self'; script-src 'self'; style-src 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            SecurityHeaders::policy(null),
        );
    }

    public function test_the_development_server_joins_scripts_styles_fonts_and_connections(): void
    {
        self::assertSame(
            "default-src 'self'; script-src 'self' http://localhost:5173; style-src 'self' http://localhost:5173; style-src-attr 'unsafe-inline'; img-src 'self' data:; font-src 'self' http://localhost:5173; connect-src 'self' http://localhost:5173 ws://localhost:5173; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            SecurityHeaders::policy('http://localhost:5173'),
        );
        self::assertStringContainsString('connect-src \'self\' https://vite.test wss://vite.test;', SecurityHeaders::policy('https://vite.test'));
    }

    public function test_every_response_carries_the_headers(): void
    {
        $response = $this->handle();

        self::assertSame('ok', $response->getContent());
        self::assertSame(SecurityHeaders::policy(null), $response->headers->get('Content-Security-Policy'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('same-origin', $response->headers->get('Referrer-Policy'));
        self::assertSame('camera=(), microphone=(), geolocation=(), payment=()', $response->headers->get('Permissions-Policy'));
        self::assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'));
        self::assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function test_https_adds_strict_transport_security(): void
    {
        self::assertSame('max-age=31536000', $this->handle('https://tenant-a.localhost/')->headers->get('Strict-Transport-Security'));
        self::assertSame(['Content-Security-Policy', 'X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy', 'Cross-Origin-Opener-Policy', 'Strict-Transport-Security'], array_keys(SecurityHeaders::headers(null, true)));
    }

    public function test_a_running_development_server_is_allowed_outside_production(): void
    {
        file_put_contents($this->hot, "http://localhost:5173\n");

        self::assertSame(SecurityHeaders::policy('http://localhost:5173'), $this->handle()->headers->get('Content-Security-Policy'));
    }

    public function test_never_in_production(): void
    {
        file_put_contents($this->hot, 'http://localhost:5173');
        $this->app->detectEnvironment(fn (): string => 'production');

        self::assertSame(SecurityHeaders::policy(null), $this->handle()->headers->get('Content-Security-Policy'));
    }

    /** @return iterable<string, array{string}> */
    public static function strangeOrigins(): iterable
    {
        yield 'a path' => ['http://localhost:5173/x'];
        yield 'a quote' => ["http://localhost:5173'"];
        yield 'another scheme' => ['ftp://localhost'];
        yield 'two origins' => ['http://a.test http://b.test'];
        yield 'empty' => [''];
    }

    #[DataProvider('strangeOrigins')]
    public function test_a_hot_file_that_is_not_an_origin_is_ignored(string $content): void
    {
        file_put_contents($this->hot, $content);

        self::assertSame(SecurityHeaders::policy(null), $this->handle()->headers->get('Content-Security-Policy'));
    }

    public function test_an_ipv6_origin_is_accepted(): void
    {
        file_put_contents($this->hot, 'http://[::1]:5173');

        self::assertStringContainsString('script-src \'self\' http://[::1]:5173;', (string) $this->handle()->headers->get('Content-Security-Policy'));
    }

    #[Requirement('NFR-PRIV-009')]
    public function test_configured_external_origins_join_images_and_connections_only(): void
    {
        $policy = SecurityHeaders::policy(null, ['https://a.example', 'https://b.example']);

        self::assertStringContainsString("img-src 'self' data: https://a.example https://b.example;", $policy);
        self::assertStringContainsString("connect-src 'self' https://a.example https://b.example;", $policy);
        self::assertStringContainsString("script-src 'self';", $policy);
        self::assertSame($policy, SecurityHeaders::headers(null, false, ['https://a.example', 'https://b.example'])['Content-Security-Policy']);
    }

    #[Requirement('NFR-PRIV-009')]
    public function test_the_configured_origins_reach_every_response_and_text_only(): void
    {
        config(['security.external_origins' => [42, 'https://maps.example']]);

        self::assertSame(['https://maps.example'], SecurityHeaders::externalOrigins());
        self::assertSame(SecurityHeaders::policy(null, ['https://maps.example']), $this->handle()->headers->get('Content-Security-Policy'));
    }
}
