<?php

declare(strict_types=1);

namespace App\Adapters\Http\Release;

use App\Platform\Release\PlatformRequirements;
use App\Platform\Release\ReleaseName;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * `POST /_deploy/reset`: after `current` moves, a deploy calls this on every site with the deploy
 * token, so that PHP drops the opcode and path caches of the old release, and reports whether the
 * web server's PHP has what the release needs (ADR-0021 items 5.2 and 5.6). Without the right token
 * it answers 403 and does nothing.
 */
final readonly class ResetController
{
    public function __construct(private ReleaseName $release) {}

    public function __invoke(Request $request): Response
    {
        $token = config()->string('deploy.token');
        $given = $request->header('X-Deploy-Token');
        if ($token === '' || ! is_string($given) || ! hash_equals($token, $given)) {
            return $this->text("refused\n", 403);
        }

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
        clearstatcache(true);

        $missing = $this->missing();

        return $this->text(
            sprintf("release %s\nplatform %s\n", $this->release->current(), $missing === [] ? 'ok' : 'missing '.implode(', ', $missing)),
            $missing === [] ? 200 : 503,
        );
    }

    /** @return list<string> */
    private function missing(): array
    {
        $file = base_path('PLATFORM.json');
        if (! is_file($file)) {
            return [];
        }

        return PlatformRequirements::fromJson((string) file_get_contents($file))->missing(PHP_VERSION, get_loaded_extensions());
    }

    private function text(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
