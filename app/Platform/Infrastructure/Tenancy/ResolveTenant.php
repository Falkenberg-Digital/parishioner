<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant of a web request from its host name alone, before cookies, the session and
 * any route run (NFR-TEN-001, ADR-0031 item 5). An unknown host gets 404; a suspended or closed
 * tenant gets 503 for every address, so nobody signs in and an existing session cannot be used
 * (FR-ADM-002).
 */
final readonly class ResolveTenant
{
    public function __construct(private TenantRegistry $registry, private Tenancy $tenancy) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->registry->forHost($request->getHost());
        if ($tenant === null) {
            abort(404);
        }
        if (! $tenant->status->isServed()) {
            abort(503);
        }
        $this->tenancy->set($tenant);

        return $next($request);
    }
}
