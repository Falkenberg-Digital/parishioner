<?php

declare(strict_types=1);

namespace App\Adapters\Http\Release;

use App\Platform\Infrastructure\Queue\DrainAddress;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use Illuminate\Http\Response;

/**
 * `GET /_drain/<signature>`: the hosting's task planner starts a drain (ADR-0020 item 3, ADR-0036
 * item 7). The answer leaves at once and the drain runs after it; a wrong signature is not found.
 */
final readonly class DrainController
{
    public function __construct(private DrainAddress $address, private DrainAfterResponse $drain) {}

    public function __invoke(string $signature): Response
    {
        if (! $this->address->accepts($signature)) {
            abort(404);
        }
        $this->drain->want();

        return new Response("draining\n", 202, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
