<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Audit;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Marks what the request records as coming from the web and from its address (ADR-0035 item 1). */
final readonly class RecordAuditSource
{
    public function __construct(private AuditContext $context) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $this->context->web($request->ip());

        return $next($request);
    }
}
