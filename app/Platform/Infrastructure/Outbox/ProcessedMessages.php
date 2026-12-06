<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Outbox;

use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * The `processed_messages` table of the current tenant (ADR-0036 item 5): a message's key is
 * recorded in the transaction that runs its handler, so the handler runs once however often the
 * message arrives; a repetition is counted instead (NFR-OPS-004).
 */
final readonly class ProcessedMessages
{
    public const string TABLE = 'processed_messages';

    public function __construct(private DatabaseManager $databases, private Clock $clock) {}

    /**
     * Runs the work once for the key.
     *
     * @param  callable(): void  $work
     * @return bool whether the work ran now
     */
    public function once(string $key, string $handler, callable $work): bool
    {
        $db = $this->databases->connection();

        return $db->transaction(function () use ($db, $key, $handler, $work): bool {
            $now = $this->clock->now();
            // A second consumer of the same key waits here until the first one commits.
            $first = $db->table(self::TABLE)->insertOrIgnore([
                'message_key' => $key,
                'handler' => $handler,
                'processed_at' => $now,
                'repeats' => 0,
            ]) === 1;
            if (! $first) {
                $db->table(self::TABLE)->where('message_key', $key)->update([
                    'repeats' => $db->raw('repeats + 1'),
                    'last_repeated_at' => $now,
                ]);

                return false;
            }
            $work();

            return true;
        });
    }
}
