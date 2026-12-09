<?php

declare(strict_types=1);

namespace App\Platform\Http;

use App\Platform\Export\FeedSettings;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What every calendar feed request passes (INT-CAL-018, INT-CAL-020, NFR-SEC-035, ADR-0102 items 10
 * and 11): only reads, within the tenant's limits per feed address and for all its feeds, with a
 * validator and the refresh interval as lifetime. A refusal leaves the token as it is.
 */
final readonly class FeedOutput
{
    private const int WINDOW = 3600;

    public function __construct(private FeedSettings $settings, private RateLimiter $limiter) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return response('', 405, ['Allow' => 'GET, HEAD']);
        }
        $token = $request->route('token');
        $budgets = ['feeds:token:'.hash('sha256', is_string($token) ? $token : '') => $this->settings->tokenLimit(), 'feeds:tenant' => $this->settings->tenantLimit()];
        foreach ($budgets as $key => $limit) {
            if ($this->limiter->tooManyAttempts($key, $limit)) {
                return response('', 429, ['Retry-After' => (string) max(1, $this->limiter->availableIn($key)), 'Cache-Control' => 'no-store']);
            }
        }
        foreach (array_keys($budgets) as $key) {
            $this->limiter->hit($key, self::WINDOW);
        }
        $response = $next($request);
        if ($response->getStatusCode() !== 200) {
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }
        $tag = '"'.hash('sha256', (string) $response->getContent()).'"';
        $response->headers->set('Cache-Control', 'private, max-age='.($this->settings->interval() * 60));
        $response->headers->set('ETag', $tag);
        if (in_array($tag, $request->getETags(), true)) {
            $response->setNotModified();
        }

        return $response;
    }
}
