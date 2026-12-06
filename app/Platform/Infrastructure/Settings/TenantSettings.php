<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Settings;

use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * The current tenant's own configuration (NFR-TEN-005, ADR-0032 item 10): one text value per key in
 * the tenant database's `settings` table. A key that was never set reads as null. Every change is
 * audited with both values (FR-ADM-029, ADR-0035).
 */
final readonly class TenantSettings
{
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function get(string $key): ?string
    {
        $value = $this->databases->connection()->table('settings')->where('key', $key)->value('value');

        return is_string($value) ? $value : null;
    }

    /**
     * Several values in one query; a key that was never set reads as null.
     *
     * @param  list<string>  $keys
     * @return array<string, string|null>
     */
    public function many(array $keys): array
    {
        $values = array_fill_keys($keys, null);
        foreach ($this->databases->connection()->table('settings')->whereIn('key', $keys)->get(['key', 'value']) as $row) {
            if (is_string($row->key ?? null) && is_string($row->value ?? null)) {
                $values[$row->key] = $row->value;
            }
        }

        return $values;
    }

    /**
     * Several values in one transaction: a failure leaves every previous value in place (FR-ADM-030,
     * ADR-0042 item 10).
     *
     * @param  array<string, string>  $values
     */
    public function putMany(array $values): void
    {
        $this->databases->connection()->transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                $this->put($key, $value);
            }
        });
    }

    public function put(string $key, string $value): void
    {
        $this->databases->connection()->transaction(function () use ($key, $value): void {
            $previous = $this->get($key);
            if ($previous === $value) {
                return;
            }
            $this->databases->connection()->table('settings')->upsert(
                [['key' => $key, 'value' => $value, 'updated_at' => $this->clock->now()]],
                ['key'],
                ['value', 'updated_at'],
            );
            $this->audit->record('settings.changed', 'setting', $key, ['value' => $previous], ['value' => $value]);
        });
    }
}
