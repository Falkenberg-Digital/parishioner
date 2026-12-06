<?php

declare(strict_types=1);

namespace App\Platform\Http;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers that protect the browser (NFR-SEC-024, ADR-0040 item 1): scripts and styles from the
 * system's own origin only, no framing, no content-type sniffing. While the Vite development server
 * runs, its origin is allowed too.
 */
final readonly class SecurityHeaders
{
    public function __construct(private Vite $vite) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        foreach (self::headers($this->devOrigin(), $request->isSecure()) as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * The headers of a response; `$devOrigin` is the Vite development server's origin while it runs.
     *
     * @return array<string, string>
     */
    public static function headers(?string $devOrigin, bool $secure): array
    {
        $headers = [
            'Content-Security-Policy' => self::policy($devOrigin),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($secure) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    public static function policy(?string $devOrigin): string
    {
        $own = $devOrigin === null ? "'self'" : "'self' {$devOrigin}";
        $connect = $devOrigin === null ? "'self'" : "'self' {$devOrigin} ".preg_replace('/^http/', 'ws', $devOrigin);

        return implode('; ', [
            "default-src 'self'",
            "script-src {$own}",
            "style-src {$own}",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src {$own}",
            "connect-src {$connect}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** The origin in Vite's hot file, never in production. */
    private function devOrigin(): ?string
    {
        if (app()->isProduction() || ! $this->vite->isRunningHot()) {
            return null;
        }
        $origin = trim((string) file_get_contents($this->vite->hotFile()));

        return preg_match('#^https?://[A-Za-z0-9.\[\]:-]+$#', $origin) === 1 ? $origin : null;
    }
}
