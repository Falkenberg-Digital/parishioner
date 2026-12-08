<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\DeliveryState;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Localisation\Regional;
use App\Platform\Outbox\Outbox;
use App\Platform\Schedule\ScheduledTask;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * Queues the day's digests (FR-NTF-009, FR-NTF-010, ADR-0096 item 8): from the tenant's digest time
 * on, one outbox message per account with the digest on, notices to mail and no digest since that
 * time today. The message's key names the account and the day, so the day has one digest at most.
 */
final readonly class DigestTask implements ScheduledTask
{
    public const string KEY = 'notices.digest';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private Regional $regional,
        private NoticeSchedule $schedule,
        private Outbox $outbox,
    ) {}

    public function name(): string
    {
        return self::KEY;
    }

    public function intervalMinutes(): int
    {
        return 15;
    }

    public function windowMinutes(): int
    {
        return 60;
    }

    public function run(): void
    {
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $now = $this->clock->now();
        $day = $now->setTimezone($zone)->format('Y-m-d');
        $moment = (new DateTimeImmutable("{$day} {$this->schedule->digestTime()}", $zone))->setTimezone(new DateTimeZone('UTC'));
        if ($now < $moment) {
            return;
        }
        $db = $this->databases->connection();
        $accounts = $db->table(NoticePreferenceTable::TABLE)
            ->where('digest', true)
            ->where(static fn (Builder $query): Builder => $query->whereNull('last_digest_at')->orWhere('last_digest_at', '<', $moment))
            ->whereExists(static fn (Builder $query): Builder => $query->from(NoticeTable::TABLE)
                ->whereColumn('change_notices.account_id', 'notice_preferences.account_id')
                ->where('digest_state', DeliveryState::Pending->value)->whereNull('read_at'))
            ->orderBy('account_id')->pluck('account_id')->all();
        foreach ($accounts as $account) {
            $key = self::KEY.':'.(is_numeric($account) ? (int) $account : 0).':'.$day;
            if ($db->table(OutboxTable::TABLE)->where('message_key', $key)->exists()) {
                continue;
            }
            $this->outbox->add($key, SendDigest::class, ['account' => is_numeric($account) ? (int) $account : 0]);
        }
    }
}
