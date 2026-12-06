<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** A tenant job of the isolation tests: notes which database it ran against. */
final class RecordTenantDatabase implements ShouldQueue
{
    use Queueable;

    /** @var list<string> */
    public static array $seen = [];

    public function handle(): void
    {
        $row = DB::selectOne('SELECT DATABASE() AS name');
        self::$seen[] = is_object($row) && isset($row->name) && is_string($row->name) ? $row->name : '';
    }
}
