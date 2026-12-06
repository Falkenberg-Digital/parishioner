<?php

declare(strict_types=1);

namespace Tests\Support\Outbox;

use App\Platform\Outbox\MessageHandler;
use Illuminate\Support\Facades\DB;

/** A consumer of the outbox tests: notes each message it handled and the database it ran against. */
final class RecordMessage implements MessageHandler
{
    /** @var list<array{string, array<string, mixed>, string}> */
    public static array $handled = [];

    public function handle(string $key, array $payload): void
    {
        $row = DB::selectOne('SELECT DATABASE() AS name');
        self::$handled[] = [$key, $payload, is_object($row) && isset($row->name) && is_string($row->name) ? $row->name : ''];
    }
}
