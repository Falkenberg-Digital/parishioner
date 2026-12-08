<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** The delivery settings of accounts (FR-USR-013 to FR-USR-015, ADR-0096 item 6). */
interface NoticePreferences
{
    /** The account's settings; an account that never saved any has the defaults. */
    public function of(int $account): NoticeSettings;

    /** Saves the account's own settings, or says why they were refused; audited. */
    public function save(int $account, NoticeSettings $settings): ?NoticeProblem;

    /** The address the digest of the account goes to, or null when it has none it may use (FR-NTF-008 criterion 3, FR-NTF-011). */
    public function digestAddress(int $account): ?string;
}
