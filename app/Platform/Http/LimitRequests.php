<?php

declare(strict_types=1);

namespace App\Platform\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bounds what a request may cost before a controller sees it (ADR-0042 items 5 and 6): a body over
 * the limit is refused with 413, and when the system's address is HTTPS a plain HTTP request is sent
 * there.
 */
final readonly class LimitRequests
{
    /** 1 MB; an upload route raises it by decision. */
    public const int BODY_BYTES = 1_048_576;

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->secure() && str_starts_with(config()->string('app.url'), 'https://')) {
            return redirect()->secure($request->getRequestUri(), 301);
        }
        $length = $request->headers->get('Content-Length');
        if (self::tooLarge(is_numeric($length) ? (int) $length : strlen($request->getContent()))) {
            abort(413);
        }

        return $next($request);
    }

    public static function tooLarge(int $bytes): bool
    {
        return $bytes > self::BODY_BYTES;
    }
}
