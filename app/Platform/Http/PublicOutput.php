<?php

declare(strict_types=1);

namespace App\Platform\Http;

use App\Platform\Publication\PublicAccess;
use App\Platform\Publication\PublicationVersion;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What every route reached without a session passes (ADR-0100 items 1, 8, 9 and 10): only reads,
 * only from the tenant's allowed origins, within the tenant's rate limits per client address and for
 * the tenant as a whole, and with validators and a short lifetime. A JSON body is kept in the
 * tenant's cache under its publication version, so a change shows at the next request and a time
 * boundary within twice the lifetime.
 */
final readonly class PublicOutput
{
    public const string METHODS = 'GET, HEAD, OPTIONS';

    public function __construct(
        private PublicAccess $access,
        private PublicationVersion $version,
        private RateLimiter $limiter,
        private Repository $cache,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return self::refusal(405, 'method_not_allowed')->withHeaders(['Allow' => self::METHODS]);
        }
        $origin = $request->headers->get('Origin');
        if ($origin !== null && ! $this->access->allows($origin)) {
            return self::refusal(403, 'origin_not_allowed');
        }
        if ($request->getMethod() === 'OPTIONS') {
            return $this->shared(response('', 204, ['Allow' => self::METHODS, 'Access-Control-Allow-Methods' => self::METHODS, 'Access-Control-Max-Age' => '600']), $origin);
        }
        $wait = $this->limited($request);
        if ($wait !== null) {
            return $this->shared(self::refusal(429, 'too_many_requests')->withHeaders(['Retry-After' => (string) $wait]), $origin);
        }
        $response = $this->cached($request, $next);
        if ($response->getStatusCode() === 404) {
            // The same answer for a record that never was and one no longer published, without a trace.
            $response = self::refusal(404, 'not_found');
        }
        $tag = '"'.hash('sha256', (string) $response->getContent()).'"';
        $response->headers->set('Cache-Control', 'public, max-age='.PublicAccess::LIFETIME);
        if ($response->getStatusCode() === 200) {
            $response->headers->set('ETag', $tag);
            if (in_array($tag, $request->getETags(), true)) {
                $response->setNotModified();
            }
        }

        return $this->shared($response, $origin);
    }

    /** Seconds until the client may ask again, or null while both budgets last. */
    private function limited(Request $request): ?int
    {
        $budgets = ['public:client:'.$request->ip() => $this->access->clientLimit(), 'public:tenant' => $this->access->tenantLimit()];
        foreach ($budgets as $key => $limit) {
            if ($this->limiter->tooManyAttempts($key, $limit)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }
        foreach (array_keys($budgets) as $key) {
            $this->limiter->hit($key, 60);
        }

        return null;
    }

    /** @param Closure(Request): Response $next */
    private function cached(Request $request, Closure $next): Response
    {
        $key = 'public.response.'.$this->version->current().'.'.hash('sha256', $request->getPathInfo().'?'.$request->getQueryString());
        $stored = $this->cache->get($key);
        if (is_string($stored)) {
            return response($stored, 200, ['Content-Type' => 'application/json']);
        }
        $response = $next($request);
        if ($response->getStatusCode() === 200 && str_starts_with((string) $response->headers->get('Content-Type'), 'application/json')) {
            $this->cache->put($key, (string) $response->getContent(), PublicAccess::LIFETIME);
        }

        return $response;
    }

    private function shared(Response $response, ?string $origin): Response
    {
        $response->headers->set('Vary', 'Origin');
        if ($origin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
        }

        return $response;
    }

    private static function refusal(int $status, string $code): JsonResponse
    {
        return response()->json(['error' => $code], $status);
    }
}
