<?php

declare(strict_types=1);

namespace App\Platform\Export;

use App\Platform\Infrastructure\Settings\TenantSettings;

/**
 * The tenant's rules for file exports (INT-EXP-020, INT-EXP-021, NFR-OPS-015, NFR-PERF-014, ADR-0103
 * items 5 to 7): the most rows one export may hold, and how many days a file made in the background
 * is kept. Up to 2,000 rows an export is answered at once.
 */
final readonly class ExportSettings
{
    /** Exports up to this many rows are answered at once; larger ones are made in the background (OQ-152). */
    public const int AT_ONCE = 2000;

    public const int CAP_DEFAULT = 20_000;

    public const int CAP_MIN = 100;

    public const int CAP_MAX = 100_000;

    public const int DAYS_DEFAULT = 7;

    public const int DAYS_MIN = 1;

    public const int DAYS_MAX = 30;

    private const string CAP_KEY = 'exports.row_cap';

    private const string DAYS_KEY = 'exports.retention_days';

    public function __construct(private TenantSettings $settings) {}

    public function cap(): int
    {
        return self::bounded($this->settings->get(self::CAP_KEY), self::CAP_DEFAULT, self::CAP_MIN, self::CAP_MAX);
    }

    public function days(): int
    {
        return self::bounded($this->settings->get(self::DAYS_KEY), self::DAYS_DEFAULT, self::DAYS_MIN, self::DAYS_MAX);
    }

    public function change(int $cap, int $days): void
    {
        $this->settings->putMany([
            self::CAP_KEY => (string) min(self::CAP_MAX, max(self::CAP_MIN, $cap)),
            self::DAYS_KEY => (string) min(self::DAYS_MAX, max(self::DAYS_MIN, $days)),
        ]);
    }

    private static function bounded(?string $value, int $default, int $min, int $max): int
    {
        return $value !== null && ctype_digit($value) ? min($max, max($min, (int) $value)) : $default;
    }
}
