<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * The values of the enumeration attributes that are fixed by the platform (ADR-0077 item 8). The
 * other enumeration attributes name an entry of a catalog of the tenant by its identifier.
 */
final class CriteriaValues
{
    public const array HOLIDAY = ['public_holiday', 'school_holiday', 'both', 'neither'];

    /** The enumeration Conflict state, and `resolved` for a conflict resolved within the tenant's period (ADR-0080 item 15). */
    public const array CONFLICT = ['none', 'soft', 'hard', 'tight_turnaround', 'resolved'];

    private const array APPROVAL = ['approved', 'approved_with_conflict', 'approved_with_tight_turnaround', 'not_approved', 'not_required'];

    private const array FIXED = [
        'booking_kind' => ['event', 'rental', 'blocked_period'],
        'status' => ['planned', 'confirmed', 'cancelled'],
        'weekday_of_start' => [1, 2, 3, 4, 5, 6, 7],
        'start_date_holiday' => self::HOLIDAY,
        'room_approval_state' => self::APPROVAL,
        'equipment_approval_state' => self::APPROVAL,
        'room_conflict' => self::CONFLICT,
        'equipment_conflict' => self::CONFLICT,
        'document_type' => ['pdf', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'],
        'occurrence_position' => ['first', 'member', 'none'],
        // The website publication state (ADR-0098 item 10).
        'web_publication' => ['ready', 'approval_outstanding', 'no_area', 'not_flagged'],
    ];

    /** @return ?list<int|string> the values an enumeration attribute takes, or null when it names catalog entries */
    public static function of(string $attribute): ?array
    {
        return self::FIXED[$attribute] ?? null;
    }

    /** @return list<string> the enumeration attributes with fixed values */
    public static function fixed(): array
    {
        return array_keys(self::FIXED);
    }
}
