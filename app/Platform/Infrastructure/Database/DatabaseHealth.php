<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Database;

use Illuminate\Database\DatabaseManager;
use Throwable;

/** Whether the application's own database connection answers, for the health address. */
final readonly class DatabaseHealth
{
    public function __construct(private DatabaseManager $databases) {}

    public function reachable(): bool
    {
        try {
            return in_array($this->databases->connection()->scalar('SELECT 1'), [1, '1'], true);
        } catch (Throwable) {
            return false;
        }
    }
}
