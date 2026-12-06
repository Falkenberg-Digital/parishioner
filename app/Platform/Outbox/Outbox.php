<?php

declare(strict_types=1);

namespace App\Platform\Outbox;

/**
 * The current tenant's outbox (ADR-0036 item 4): a message added here is written in the caller's
 * transaction, so it exists exactly when the change that caused it was committed. The drain relays
 * it to the tenant's queue, and its handler runs once for its key (NFR-OPS-004, NFR-OPS-007).
 */
interface Outbox
{
    /**
     * @param  string  $key  unique in the tenant, for example `booking.changed:42:7`
     * @param  class-string<MessageHandler>  $handler
     * @param  array<string, mixed>  $payload  plain values that survive JSON
     */
    public function add(string $key, string $handler, array $payload): void;
}
