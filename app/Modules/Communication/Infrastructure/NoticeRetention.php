<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Platform\Audit\AuditTrail;
use App\Platform\Schedule\ScheduledTask;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * Removes the notices older than the tenant's maximum age, when it set one (FR-NTF-017, ADR-0096
 * item 11), and records how many in the audit trail.
 */
final readonly class NoticeRetention implements ScheduledTask
{
    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit, private NoticeSchedule $schedule) {}

    public function name(): string
    {
        return 'notices.retention';
    }

    public function intervalMinutes(): int
    {
        return 1440;
    }

    public function windowMinutes(): int
    {
        return 720;
    }

    public function run(): void
    {
        $age = $this->schedule->maxAge();
        if ($age === null) {
            return;
        }
        $deleted = $this->databases->connection()->table(NoticeTable::TABLE)->where('created_at', '<', $this->clock->now()->modify("-{$age} days"))->delete();
        if ($deleted > 0) {
            $this->audit->record('notices.expired', 'change_notice', null, null, ['deleted' => $deleted, 'days' => $age]);
        }
    }
}
