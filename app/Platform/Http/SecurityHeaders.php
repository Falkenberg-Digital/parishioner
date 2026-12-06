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
        foreach (self::headers($this->devOrigin(), $request->isSecure(), self::externalOrigins()) as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * The headers of a response; `$devOrigin` is the Vite development server's origin while it runs.
     *
     * @param  list<string>  $external  the external origins of the configuration (ADR-0042 item 8)
     * @return array<string, string>
     */
    public static function headers(?string $devOrigin, bool $secure, array $external = []): array
    {
        $headers = [
            'Content-Security-Policy' => self::policy($devOrigin, $external),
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

    /** @param list<string> $external images and requests may also go to these origins */
    public static function policy(?string $devOrigin, array $external = []): string
    {
        $own = $devOrigin === null ? "'self'" : "'self' {$devOrigin}";
        $connect = $devOrigin === null ? "'self'" : "'self' {$devOrigin} ".preg_replace('/^http/', 'ws', $devOrigin);
        $others = implode('', array_map(static fn (string $origin): string => " {$origin}", $external));

        return implode('; ', [
            "default-src 'self'",
            "script-src {$own}",
            "style-src {$own}",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data:{$others}",
            "font-src {$own}",
            "connect-src {$connect}{$others}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** @return list<string> */
    public static function externalOrigins(): array
    {
        return array_values(array_filter(config()->array('security.external_origins'), is_string(...)));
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
