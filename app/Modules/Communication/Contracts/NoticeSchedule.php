<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** The tenant's settings of notices (FR-NTF-010, FR-NTF-017, ADR-0096 items 8 and 11). */
interface NoticeSchedule
{
    public const string DEFAULT_DIGEST_TIME = '07:00';

    public const int MAX_AGE = 3650;

    /** The local time of day the digest is sent at, `HH:MM`. */
    public function digestTime(): string;

    /** The age in days after which a notice is removed, or null when notices stay until deleted. */
    public function maxAge(): ?int;

    /** Saves both, or says why they were refused; audited. */
    public function save(string $digestTime, ?int $maxAge, int $account): ?NoticeProblem;
}
