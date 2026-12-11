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
use App\Platform\Http\Correlate;
use App\Platform\Http\ErrorResponses;
use App\Platform\PlatformServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as Context;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Requirement;
use Tests\TestCase;

#[CoversClass(Correlate::class)]
#[CoversClass(ErrorResponses::class)]
#[Requirement('NFR-OPS-013')]
#[UsesClass(AccountsServiceProvider::class)]
#[UsesClass(PeopleServiceProvider::class)]
#[UsesClass(RegistrationServiceProvider::class)]
#[UsesClass(ListsServiceProvider::class)]
#[UsesClass(CommunicationServiceProvider::class)]
#[UsesClass(SchedulingServiceProvider::class)]
#[UsesClass(PlatformServiceProvider::class)]
#[UsesClass(HttpServiceProvider::class)]
#[UsesClass(MetricsServiceProvider::class)]
final class CorrelateTest extends TestCase
{
    private function context(): Context
    {
        return $this->app->make(Context::class);
    }

    public function test_each_request_gets_a_fresh_identifier_in_the_context_and_the_response(): void
    {
        $seen = null;
        $request = Request::create('/');
        $request->headers->set('X-Request-Id', 'chosen-by-the-client');

        $response = (new Correlate($this->context()))->handle($request, function () use (&$seen): Response {
            $seen = $this->context()->get('correlation');

            return new Response('ok');
        });

        self::assertIsString($seen);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $seen);
        self::assertSame($seen, $response->headers->get('X-Request-Id'));

        (new Correlate($this->context()))->handle(Request::create('/'), fn (): Response => new Response('ok'));
        self::assertNotSame($seen, $this->context()->get('correlation'));
    }

    public function test_work_without_an_identifier_gets_one_and_keeps_it(): void
    {
        $this->context()->forget('correlation');

        $first = Correlate::of($this->context());

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first);
        self::assertSame($first, Correlate::of($this->context()));
        $this->context()->add('correlation', '');
        self::assertNotSame('', Correlate::of($this->context()));
    }

    #[Requirement('NFR-SEC-025')]
    public function test_a_json_error_names_the_identifier(): void
    {
        $this->context()->add('correlation', 'abc');

        $error = ErrorResponses::withCorrelation(new JsonResponse(['message' => 'Server Error'], 500));
        self::assertInstanceOf(JsonResponse::class, $error);
        self::assertSame(['message' => 'Server Error', 'correlation' => 'abc'], $error->getData(true));
        $notFound = ErrorResponses::withCorrelation(new JsonResponse('Not found', 404));
        self::assertInstanceOf(JsonResponse::class, $notFound);
        self::assertSame(['message' => 'Not found', 'correlation' => 'abc'], $notFound->getData(true));
    }

    public function test_other_responses_stay_as_they_are(): void
    {
        $this->context()->add('correlation', 'abc');
        $page = new Response('<p>error</p>', 500);
        $fine = new JsonResponse(['ok' => true], 200);
        $redirect = new JsonResponse(['to' => '/'], 399);

        self::assertSame($page, ErrorResponses::withCorrelation($page));
        self::assertSame('<p>error</p>', $page->getContent());
        self::assertSame(['ok' => true], ErrorResponses::withCorrelation($fine)->getData(true));
        self::assertSame(['to' => '/'], ErrorResponses::withCorrelation($redirect)->getData(true));
    }
}
