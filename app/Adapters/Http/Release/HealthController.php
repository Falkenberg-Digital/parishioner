<?php

declare(strict_types=1);

namespace App\Adapters\Http\Release;

use App\Platform\Infrastructure\Database\DatabaseHealth;
use App\Platform\Release\ReleaseName;
use App\Platform\Release\ReleaseVersion;
use Illuminate\Http\Response;

/**
 * `GET /healthz`: names the release this site serves and its version (ADR-0107) and fails while the database does not
 * answer. A deploy waits until every site names the new release (ADR-0021 item 5, NFR-OPS-011).
 */
final readonly class HealthController
{
    public function __construct(private ReleaseName $release, private ReleaseVersion $version, private DatabaseHealth $database) {}

    public function __invoke(): Response
    {
        $healthy = $this->database->reachable();

        return new Response(
            sprintf("release %s\nversion %s\ndatabase %s\n", $this->release->current(), $this->version->current(), $healthy ? 'ok' : 'unreachable'),
            $healthy ? 200 : 503,
            ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }
}
