<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Outbox;

use App\Platform\Outbox\MessageHandler;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use UnexpectedValueException;

/** A message of the outbox on its way to its handler, once per key (ADR-0036 items 4 and 5). */
final class DeliverMessage implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $payload */
    public function __construct(public readonly string $key, public readonly string $handler, public readonly array $payload) {}

    public function handle(Container $container, ProcessedMessages $processed): void
    {
        $handler = $container->make($this->handler);
        if (! $handler instanceof MessageHandler) {
            throw new UnexpectedValueException("The handler of the message {$this->key} is not a message handler.");
        }
        $processed->once($this->key, $this->handler, fn () => $handler->handle($this->key, $this->payload));
    }
}
