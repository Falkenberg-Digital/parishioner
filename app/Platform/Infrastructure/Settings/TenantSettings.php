<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Settings;

use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * The current tenant's own configuration (NFR-TEN-005, ADR-0032 item 10): one text value per key in
 * the tenant database's `settings` table. A key that was never set reads as null.
 */
final readonly class TenantSettings
{
    public function __construct(private DatabaseManager $databases, private Clock $clock) {}

    public function get(string $key): ?string
    {
        $value = $this->databases->connection()->table('settings')->where('key', $key)->value('value');

        return is_string($value) ? $value : null;
    }

    public function put(string $key, string $value): void
    {
        $this->databases->connection()->table('settings')->upsert(
            [['key' => $key, 'value' => $value, 'updated_at' => $this->clock->now()]],
            ['key'],
            ['value', 'updated_at'],
        );
    }
}
