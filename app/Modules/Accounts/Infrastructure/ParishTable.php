<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/** The `parishes` table of the current tenant. */
final readonly class ParishTable implements Parishes
{
    public function __construct(private DatabaseManager $databases, private Clock $clock) {}

    public function all(): array
    {
        $rows = $this->databases->connection()->table('parishes')
            ->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('name')
            ->get(['id', 'name', 'short_code', 'active']);
        $parishes = [];
        foreach ($rows as $row) {
            $fields = get_object_vars($row);
            $parishes[] = new ParishSummary(self::int($fields['id'] ?? 0), self::text($fields['name'] ?? ''), self::text($fields['short_code'] ?? ''), (bool) ($fields['active'] ?? false));
        }

        return $parishes;
    }

    public function add(string $name, string $shortCode): int
    {
        $now = $this->clock->now();

        return self::int($this->databases->connection()->table('parishes')->insertGetId([
            'name' => $name,
            'short_code' => $shortCode,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
