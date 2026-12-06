<?php

declare(strict_types=1);

namespace App\Platform\Outbox;

/**
 * Consumes a message of the outbox (ADR-0036 item 5). It runs inside the transaction that records
 * its key, so its database changes happen once; an effect outside the database (a mail) is made
 * after that transaction and keyed by the same key.
 */
interface MessageHandler
{
    /** @param array<string, mixed> $payload */
    public function handle(string $key, array $payload): void;
}
