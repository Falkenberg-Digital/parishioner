<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** The release notes of the product, the same for every tenant (FR-NTF-026 to FR-NTF-029, ADR-0096 item 14). */
interface ReleaseNotes
{
    /** @return list<ReleaseNote> newest first, each marked new when the account has not seen it */
    public function all(int $account): array;

    /** The note of a key, or null. */
    public function find(string $key, int $account): ?ReleaseNote;

    /** How many notes the account has not seen. */
    public function unseen(int $account): int;

    /** Records that the account has seen every note there is. */
    public function seen(int $account): void;
}
