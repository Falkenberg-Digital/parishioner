<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * Words a recipient's notices in the current language (NFR-I18N-016, ADR-0096 items 4 and 7): for
 * the inbox and for the digest alike. An interface adapter provides it, since only an adapter knows
 * how names and values read.
 */
interface NoticeWording
{
    /**
     * The notices grouped by booking, the group with the newest notice first, each group newest
     * first. A booking the account may no longer read has no title and no lines.
     *
     * @param  list<Notice>  $notices
     * @return list<array{booking: int, title: ?string, notices: list<array{id: int, summary: string, lines: list<string>, read: bool, at: string}>}>
     */
    public function grouped(array $notices, int $account): array;
}
