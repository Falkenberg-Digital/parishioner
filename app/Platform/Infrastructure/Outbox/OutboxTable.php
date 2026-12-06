<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Outbox;

use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Outbox\MessageHandler;
use App\Platform\Outbox\Outbox;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use JsonException;

/**
 * The `outbox` table of the current tenant (ADR-0036 item 4): rows are added in the caller's
 * transaction and marked relayed by the drain, which then queues them as `DeliverMessage`.
 */
final readonly class OutboxTable implements Outbox
{
    public const string TABLE = 'outbox';

    /** Messages relayed per tenant and drain; the rest wait for the next one. */
    public const int BATCH = 100;

    public function __construct(private DatabaseManager $databases, private Clock $clock, private DrainAfterResponse $drain) {}

    public function add(string $key, string $handler, array $payload): void
    {
        if (! is_subclass_of($handler, MessageHandler::class)) {
            throw new InvalidArgumentException("The handler of the message {$key} is not a message handler.");
        }
        try {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $error) {
            throw new InvalidArgumentException("The payload of the message {$key} is not JSON.", 0, $error);
        }
        $this->db()->table(self::TABLE)->insert([
            'message_key' => $key,
            'handler' => $handler,
            'payload' => $encoded,
            'created_at' => $this->clock->now(),
        ]);
        // A request that added a message drains after its response (ADR-0036 item 7).
        $this->drain->want();
    }

    /**
     * Queues the oldest unrelayed messages and marks them relayed. A crash between the two queues a
     * message again later, which its consumer absorbs (NFR-OPS-007).
     *
     * @param  callable(DeliverMessage): void  $queue
     * @return int the number relayed
     */
    public function relay(callable $queue): int
    {
        $rows = $this->db()->table(self::TABLE)->whereNull('relayed_at')->orderBy('id')->limit(self::BATCH)->get();
        foreach ($rows as $row) {
            $fields = get_object_vars($row);
            $payload = json_decode(is_string($fields['payload'] ?? null) ? $fields['payload'] : '{}', true);
            $queue(new DeliverMessage(
                is_string($fields['message_key'] ?? null) ? $fields['message_key'] : '',
                is_string($fields['handler'] ?? null) ? $fields['handler'] : '',
                self::fields($payload),
            ));
            $this->db()->table(self::TABLE)->where('id', $fields['id'] ?? null)->update(['relayed_at' => $this->clock->now()]);
        }

        return count($rows);
    }

    /** @return array<string, mixed> */
    private static function fields(mixed $payload): array
    {
        $fields = [];
        foreach (is_array($payload) ? $payload : [] as $name => $value) {
            $fields[(string) $name] = $value;
        }

        return $fields;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
