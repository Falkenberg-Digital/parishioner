<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use App\Platform\Outbox\MessageHandler;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * Turns a change notice of the outbox into a job of its own (ADR-0100 item 12): the request to the
 * website is an effect outside the database, so it runs after the outbox's transaction, with its
 * own attempts spread over a day.
 */
final readonly class NotifyWebsite implements MessageHandler
{
    public function __construct(private Dispatcher $bus) {}

    public function handle(string $key, array $payload): void
    {
        $kind = is_string($payload['kind'] ?? null) ? $payload['kind'] : '';
        $record = is_int($payload['record'] ?? null) ? $payload['record'] : 0;
        $at = is_string($payload['changedAt'] ?? null) ? $payload['changedAt'] : '';
        if ($kind !== '' && $record > 0) {
            $this->bus->dispatch(new SendWebsiteNotice($kind, $record, $at));
        }
    }
}
