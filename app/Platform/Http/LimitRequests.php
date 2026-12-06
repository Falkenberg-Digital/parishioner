<?php

declare(strict_types=1);

namespace App\Platform\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bounds what a request may cost before a controller sees it (ADR-0042 items 5 and 6, ADR-0053
 * item 3): a body over the limit is refused with 413, and when the system's address is HTTPS a plain HTTP request is sent
 * there.
 */
final readonly class LimitRequests
{
    /** 1 MB; an upload route raises it by decision. */
    public const int BODY_BYTES = 1_048_576;

    /** 21 MB for the routes that take a document of up to 20 MB (ADR-0053 item 3). */
    public const int UPLOAD_BYTES = 22_020_096;

    /** The upload routes: a booking's documents and the file of one of them. */
    private const string UPLOADS = '#^bookings/\d+/documents(/\d+/file)?$#';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->secure() && str_starts_with(config()->string('app.url'), 'https://')) {
            return redirect()->secure($request->getRequestUri(), 301);
        }
        $length = $request->headers->get('Content-Length');
        if (self::tooLarge(is_numeric($length) ? (int) $length : strlen($request->getContent()), $request->isMethod('POST') && preg_match(self::UPLOADS, $request->path()) === 1)) {
            abort(413);
        }

        return $next($request);
    }

    public static function tooLarge(int $bytes, bool $upload = false): bool
    {
        return $bytes > ($upload ? self::UPLOAD_BYTES : self::BODY_BYTES);
    }
}
