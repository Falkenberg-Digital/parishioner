<?php

declare(strict_types=1);

use App\Adapters\Http\Middleware\HandleAppearance;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Modules\Accounts\Infrastructure\EnforceSessionLimits;
use App\Modules\Accounts\Infrastructure\RequireAccountSetup;
use App\Platform\Http\Correlate;
use App\Platform\Http\ErrorResponses;
use App\Platform\Http\FeedOutput;
use App\Platform\Http\LimitRequests;
use App\Platform\Http\PublicOutput;
use App\Platform\Http\RefuseCredentialsInAddress;
use App\Platform\Http\SecurityHeaders;
use App\Platform\Infrastructure\Audit\RecordAuditSource;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Infrastructure\Tenancy\ResolveTenant;
use App\Platform\Localisation\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], __DIR__.'/../routes/release.php');
            // Public output (ADR-0100): the tenant from the host name, no cookies and no session.
            Route::middleware([ResolveTenant::class, RecordAuditSource::class, PublicOutput::class])->group(__DIR__.'/../routes/public.php');
            // Calendar feeds (ADR-0102): the tenant from the host name, no cookies and no session.
            Route::middleware([ResolveTenant::class, RecordAuditSource::class, FeedOutput::class])->group(__DIR__.'/../routes/feeds.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every response: a correlation identifier first, the headers that protect the browser (ADR-0040);
        // then HTTPS and the size of the body (ADR-0042 items 5 and 6).
        $middleware->prepend([Correlate::class, LimitRequests::class]);
        $middleware->append(SecurityHeaders::class);
        // A request that queued work drains after its response (ADR-0020 item 3, ADR-0036 item 7).
        $middleware->append(DrainAfterResponse::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // The tenant comes from the host name, before cookies, the session and every route (ADR-0031 item 5);
        // a credential in the address is refused before the session is read (ADR-0042 item 2).
        $middleware->web(prepend: [ResolveTenant::class, RecordAuditSource::class, RefuseCredentialsInAddress::class]);

        $middleware->web(append: [
            // Before anything reads the signed-in account: a session past its limits ends here (ADR-0033 item 1).
            EnforceSessionLimits::class,
            RequireAccountSetup::class,
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('public/*') || $request->expectsJson(),
        );
        // A JSON error names the correlation identifier the user can quote (ADR-0040 item 5).
        $exceptions->respond(fn (Response $response): Response => ErrorResponses::withCorrelation($response));
    })->create();
