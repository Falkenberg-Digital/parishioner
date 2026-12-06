<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Platform\Http\Correlate;
use App\Platform\Http\ErrorResponses;
use App\Platform\Http\SecurityHeaders;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Every response protects the browser; a failure shows a plain page with its correlation identifier (ADR-0040). */
#[CoversClass(SecurityHeaders::class)]
#[CoversClass(Correlate::class)]
#[CoversClass(ErrorResponses::class)]
final class HeadersAndErrorsTest extends TestCase
{
    use TenantDatabases;

    private const string INTERNAL = 'SELECT hidden_column FROM /var/www/html/config';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->get('/test/failure/{status}', static function (int $status): never {
            throw $status === 500 ? new RuntimeException(self::INTERNAL) : new HttpException($status, self::INTERNAL);
        });
    }

    #[Requirement('NFR-SEC-024')]
    #[Requirement('NFR-OPS-013')]
    public function test_pages_redirects_and_errors_carry_the_headers_and_a_correlation_identifier(): void
    {
        $responses = [
            $this->get(route('login')),
            $this->get(route('dashboard')),
            $this->get('/no/such/page'),
            $this->actingAs(AccountFactory::new()->create())->get(route('dashboard')),
        ];

        $ids = [];
        foreach ($responses as $response) {
            $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
            $policy = (string) $response->headers->get('Content-Security-Policy');
            self::assertStringContainsString("frame-ancestors 'none'", $policy);
            self::assertStringContainsString("script-src 'self';", $policy);
            $ids[] = $response->headers->get('X-Request-Id');
        }
        self::assertCount(4, array_unique($ids));
    }

    /** @return iterable<string, array{int}> */
    public static function statuses(): iterable
    {
        foreach ([403, 404, 419, 429, 500, 503] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('statuses')]
    #[Requirement('NFR-SEC-025')]
    public function test_a_failure_shows_a_plain_page_without_internal_detail(int $status): void
    {
        $response = $this->get("/test/failure/{$status}", ['Accept-Language' => 'de']);

        $response->assertStatus($status)->assertSee(__("errors.{$status}.title"))->assertSee(__("errors.{$status}.text"))->assertDontSee(self::INTERNAL);
        $response->assertDontSee('vendor/laravel')->assertDontSee('RuntimeException')->assertDontSee('<script', false);
        $id = (string) $response->headers->get('X-Request-Id');
        if ($status >= 500) {
            $response->assertSee($id);
        } else {
            $response->assertDontSee($id);
        }
    }

    #[Requirement('NFR-SEC-025')]
    #[Requirement('NFR-OPS-013')]
    public function test_a_json_failure_names_the_correlation_identifier(): void
    {
        $response = $this->getJson('/test/failure/500');

        $response->assertStatus(500)->assertExactJson(['message' => 'Server Error', 'correlation' => $response->headers->get('X-Request-Id')]);
    }

    public function test_an_unknown_address_is_answered_in_english_with_the_error_page(): void
    {
        $this->get('/no/such/page')->assertNotFound()->assertSee('Page not found')->assertSee('Back to the beginning');
    }
}
