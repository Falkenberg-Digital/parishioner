<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The first trigger of ADR-0020 item 3: a request that queued work drains after its response was
 * sent (PHP-FPM finishes the response before `terminate` runs), so the work leaves within seconds.
 */
final class DrainAfterResponse
{
    private bool $wanted = false;

    /** @param Closure(): Drain $drain resolved only when a drain is wanted, since the outbox asks for one too */
    public function __construct(private readonly Closure $drain) {}

    /** Asks for a drain once this request's response is out. */
    public function want(): void
    {
        $this->wanted = true;
    }

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($this->wanted) {
            $this->wanted = false;
            ($this->drain)()->run();
        }
    }
}
