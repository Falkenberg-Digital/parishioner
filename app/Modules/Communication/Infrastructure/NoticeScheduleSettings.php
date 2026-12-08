<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\NoticeProblem;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Modules\Communication\Domain\NoticeRules;
use App\Platform\Infrastructure\Settings\TenantSettings;

/** The tenant's digest time and maximum age of notices, as tenant settings (ADR-0096 items 8 and 11). */
final readonly class NoticeScheduleSettings implements NoticeSchedule
{
    public const string DIGEST_TIME = 'notices.digest_time';

    /** Days; the empty value means notices stay until they are deleted. */
    public const string MAX_AGE_KEY = 'notices.max_age';

    public function __construct(private TenantSettings $settings) {}

    public function digestTime(): string
    {
        $time = $this->settings->get(self::DIGEST_TIME);

        return $time !== null && NoticeRules::time($time) ? $time : self::DEFAULT_DIGEST_TIME;
    }

    public function maxAge(): ?int
    {
        $age = $this->settings->get(self::MAX_AGE_KEY);

        return $age !== null && ctype_digit($age) && NoticeRules::age((int) $age) ? (int) $age : null;
    }

    public function save(string $digestTime, ?int $maxAge, int $account): ?NoticeProblem
    {
        if (! NoticeRules::time($digestTime)) {
            return NoticeProblem::InvalidTime;
        }
        if ($maxAge !== null && ! NoticeRules::age($maxAge)) {
            return NoticeProblem::InvalidAge;
        }
        // Each change is audited by the settings themselves.
        $this->settings->putMany([self::DIGEST_TIME => $digestTime, self::MAX_AGE_KEY => $maxAge === null ? '' : (string) $maxAge]);

        return null;
    }
}
