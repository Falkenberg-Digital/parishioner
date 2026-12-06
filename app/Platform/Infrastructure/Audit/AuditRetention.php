<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Audit;

use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Schedule\ScheduledTask;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * The scheduled task `audit.retention` (ADR-0035 item 6, ADR-0036 item 8, NFR-SEC-038): once a day
 * it removes the records older than the tenant setting `audit.retention_months` (default 24, never
 * below 6) and records the removal in the trail.
 */
final readonly class AuditRetention implements ScheduledTask
{
    public const string SETTING = 'audit.retention_months';

    public const int DEFAULT_MONTHS = 24;

    public const int MINIMUM_MONTHS = 6;

    public function __construct(
        private AuditTable $table,
        private AuditTrail $audit,
        private TenantSettings $settings,
        private Clock $clock,
        private DatabaseManager $databases,
    ) {}

    public function name(): string
    {
        return 'audit.retention';
    }

    public function intervalMinutes(): int
    {
        return 24 * 60;
    }

    public function windowMinutes(): int
    {
        return 6 * 60;
    }

    public function months(): int
    {
        $value = $this->settings->get(self::SETTING);
        $months = $value !== null && ctype_digit($value) ? (int) $value : self::DEFAULT_MONTHS;

        return max(self::MINIMUM_MONTHS, $months);
    }

    public function run(): void
    {
        $months = $this->months();
        $before = $this->clock->now()->modify("-{$months} months");
        $this->databases->connection()->transaction(function () use ($months, $before): void {
            $removed = $this->table->expire($before);
            if ($removed > 0) {
                $this->audit->record('audit.records-removed', 'audit-trail', null, null, [
                    'removed' => $removed,
                    'before' => $before->format(DATE_ATOM),
                    'months' => $months,
                ]);
            }
        });
    }
}
