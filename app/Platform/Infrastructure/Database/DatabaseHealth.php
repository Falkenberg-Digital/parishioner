<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Database;

use Illuminate\Database\DatabaseManager;
use Throwable;

/** Whether the central database answers, for the health address; it needs no tenant (ADR-0031 item 5). */
final readonly class DatabaseHealth
{
    public function __construct(private DatabaseManager $databases) {}

    public function reachable(): bool
    {
        try {
            return in_array($this->databases->connection('central')->scalar('SELECT 1'), [1, '1'], true);
        } catch (Throwable) {
            return false;
        }
    }
}
