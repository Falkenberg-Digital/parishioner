<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * The export profiles of the accounts (FR-USR-018, ADR-0102 item 1). An account sees and changes
 * only its own; at most one is its default, and a name is used once per account.
 */
interface ExportProfiles
{
    public const int NAME_LENGTH = 100;

    /** @return list<ExportProfile> the account's profiles by name */
    public function of(int $account): array;

    public function find(int $account, int $profile): ?ExportProfile;

    /**
     * The new profile's id, or null when the account already has a profile of that name.
     *
     * @param  array<string, bool|int|string|null>  $file  the options of a file export
     */
    public function add(int $account, string $name, FeedFormat $format, bool $default, array $file = []): ?int;

    /**
     * False when the profile is not the account's or the name is taken by another of its profiles.
     *
     * @param  array<string, bool|int|string|null>  $file  the options of a file export
     */
    public function change(int $account, int $profile, string $name, FeedFormat $format, bool $default, array $file = []): bool;

    /** The account's default profile, if it has one. */
    public function default(int $account): ?ExportProfile;

    public function delete(int $account, int $profile): bool;

    /** The feed format of the named profile, else of the account's default, else the standard one. */
    public function feedFormat(int $account, ?int $profile = null): FeedFormat;
}
