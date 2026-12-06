<?php

declare(strict_types=1);

namespace App\Platform\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a correlation identifier of its own (NFR-OPS-013, ADR-0040 item 2): in Laravel's
 * context, so every log record and every job the request queues carries it, and in `X-Request-Id`.
 * An identifier the client sends is not trusted.
 */
final readonly class Correlate
{
    public const string KEY = 'correlation';

    public const string HEADER = 'X-Request-Id';

    public function __construct(private Context $context) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $this->context->add(self::KEY, self::newIdentifier());
        $response = $next($request);
        $response->headers->set(self::HEADER, self::of($this->context));

        return $response;
    }

    /** The identifier of the current request or job; one is made if there is none yet. */
    public static function of(Context $context): string
    {
        $current = $context->get(self::KEY);
        if (is_string($current) && $current !== '') {
            return $current;
        }
        $context->add(self::KEY, $id = self::newIdentifier());

        return $id;
    }

    public static function newIdentifier(): string
    {
        return bin2hex(random_bytes(16));
    }
}
