<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** A job of the drain tests that fails on every attempt. */
final class AlwaysFails implements ShouldQueue
{
    use Queueable;

    public static int $tries = 0;

    public function handle(): void
    {
        self::$tries++;

        throw new RuntimeException('The mail server did not answer (attempt '.self::$tries.').');
    }
}
