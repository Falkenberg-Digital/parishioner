<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

/**
 * The release notes of the product, shipped with the code and the same for every tenant (FR-NTF-026,
 * FR-NTF-028, ADR-0096 item 14): each a key and its day, newest first. Title, summary and details
 * are the translations `release_notes.<key>.title`, `.summary` and `.details`.
 */
final class ReleaseNoteCatalog
{
    public const array NOTES = [
        'notices' => '2026-12-08',
        'directory_and_absences' => '2026-12-08',
        'lists_and_calendars' => '2026-12-07',
    ];
}
