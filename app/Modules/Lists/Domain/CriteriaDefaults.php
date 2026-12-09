<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * The criteria catalog every tenant starts with (FR-SRC-023, ADR-0076 items 2 and 6): each attribute
 * with its type, the booking kinds that have it, its section and, for a reference, the record it
 * points to. The attributes of an optional module are offered only with it (ADR-0104 item 3). An attribute
 * whose values no feature stores yet waits: it stands in the table and is not shipped (ADR-0077
 * item 6).
 *
 * @phpstan-type Shipped array{type: string, kinds: list<string>, section: string, reference: ?string, module: ?string, operators: ?list<string>}
 */
final class CriteriaDefaults
{
    private const array ALL = ['event', 'rental', 'blocked_period'];

    private const array EVENT = ['event'];

    private const array BOOKED = ['event', 'rental'];

    /** The sections of the catalog in the order they are shown (FR-SRC-015). */
    public const array SECTIONS = ['time_and_kind', 'texts', 'people', 'service', 'registration', 'places', 'rentals_and_blocks', 'publication', 'series', 'record'];

    /** Each attribute: type, kinds, section, then the referenced record and the optional module. */
    private const array ATTRIBUTES = [
        'booking_kind' => ['enum', self::ALL, 'time_and_kind'],
        'status' => ['enum', self::EVENT, 'time_and_kind'],
        'start' => ['datetime', self::ALL, 'time_and_kind'],
        'end' => ['datetime', self::ALL, 'time_and_kind'],
        'duration' => ['duration', self::EVENT, 'time_and_kind'],
        'weekday_of_start' => ['enum', self::ALL, 'time_and_kind'],
        'start_date_holiday' => ['enum', self::ALL, 'time_and_kind'],
        'title' => ['text', self::ALL, 'texts'],
        'short_title' => ['text', self::EVENT, 'texts'],
        'topic' => ['text', self::EVENT, 'texts'],
        'description' => ['text', self::EVENT, 'texts'],
        'internal_remarks' => ['text', self::EVENT, 'texts'],
        'print_channel_text' => ['text', self::EVENT, 'texts'],
        'full_text' => ['text', self::ALL, 'texts'],
        'organizer' => ['reference_list', self::EVENT, 'people', 'person'],
        'internal_contact_only' => ['boolean', self::EVENT, 'people'],
        'contributors' => ['reference_list', self::EVENT, 'people', 'person'],
        'involved_persons' => ['reference_list', self::EVENT, 'people', 'person'],
        'assigned_role' => ['enum', self::EVENT, 'people'],
        'role_assignment' => ['reference_list', self::EVENT, 'people', 'person'],
        'assigned_person_absent' => ['boolean', self::EVENT, 'people'],
        'registration_person' => ['reference', self::EVENT, 'registration', 'person', 'registration'],
        'registration_deadline' => ['date', self::EVENT, 'registration', null, 'registration'],
        'registration_entry_count' => ['number', self::EVENT, 'registration', null, 'registration'],
        'service_kind' => ['enum', self::EVENT, 'service'],
        'service_team' => ['reference_list', self::EVENT, 'service', 'person_group'],
        'service_responsible' => ['reference', self::EVENT, 'service', 'person'],
        'collection' => ['boolean', self::EVENT, 'service'],
        'collection_purpose' => ['text', self::EVENT, 'service'],
        'duty_week' => ['reference', self::EVENT, 'service', 'duty_week', 'duty_rosters'],
        'parishes' => ['reference_list', self::ALL, 'places', 'parish'],
        'buildings' => ['reference_list', self::ALL, 'places', 'building'],
        'rooms' => ['reference_list', self::ALL, 'places', 'room'],
        'room_groups' => ['reference_list', self::ALL, 'places', 'room_group'],
        'room_approval_state' => ['enum', self::BOOKED, 'places'],
        'room_conflict' => ['enum', self::ALL, 'places'],
        'equipment' => ['reference_list', self::ALL, 'places', 'equipment'],
        'equipment_approval_state' => ['enum', self::BOOKED, 'places'],
        'equipment_conflict' => ['enum', self::ALL, 'places'],
        'rental_status' => ['enum', ['rental'], 'rentals_and_blocks'],
        'renter' => ['reference', ['rental'], 'rentals_and_blocks', 'person'],
        'blocked_reason' => ['enum', ['blocked_period'], 'rentals_and_blocks'],
        'baptism_possible' => ['boolean', self::EVENT, 'service'],
        'organist_settled' => ['boolean', self::EVENT, 'service'],
        'notice_board' => ['boolean', self::EVENT, 'publication'],
        'local_press' => ['boolean', self::EVENT, 'publication'],
        'has_image' => ['boolean', self::EVENT, 'publication'],
        'document_type' => ['enum', self::EVENT, 'publication'],
        'publication_areas' => ['reference_list', self::EVENT, 'publication', 'publication_area'],
        'print_channel' => ['reference_list', self::EVENT, 'publication', 'print_channel'],
        'advertising_channel' => ['reference_list', self::EVENT, 'publication', 'advertising_channel'],
        'web_publication' => ['enum', self::EVENT, 'publication'],
        'series' => ['reference', self::EVENT, 'series', 'series'],
        'occurrence_position' => ['enum', self::EVENT, 'series'],
        'created_by' => ['reference', self::ALL, 'record', 'person'],
        'created_at' => ['datetime', self::ALL, 'record'],
        'last_changed_by' => ['reference', self::ALL, 'record', 'person'],
        'last_changed_at' => ['datetime', self::ALL, 'record'],
    ];

    /** The attributes that wait for the feature that stores their values (ADR-0077 item 6). */
    public const array WAITING = ['print_channel_text', 'registration_entry_count', 'service_team', 'collection', 'collection_purpose', 'baptism_possible', 'organist_settled', 'has_image'];

    /** The attributes that take fewer operators than their type (ADR-0077 item 8). */
    private const array OPERATORS = ['full_text' => ['contains', 'does_not_contain']];

    /**
     * The whole table of FR-SRC-023 by name, in its order, without the attributes of an optional
     * module that is not among the enabled ones.
     *
     * @param  list<string>  $modules  the optional modules enabled for the tenant
     * @return array<string, Shipped>
     */
    public static function table(array $modules = []): array
    {
        $table = [];
        foreach (self::ATTRIBUTES as $name => $attribute) {
            $module = $attribute[4] ?? null;
            if ($module === null || in_array($module, $modules, true)) {
                $table[$name] = ['type' => $attribute[0], 'kinds' => $attribute[1], 'section' => $attribute[2], 'reference' => $attribute[3] ?? null, 'module' => $module, 'operators' => self::OPERATORS[$name] ?? null];
            }
        }

        return $table;
    }

    /** The record an attribute points to, whichever module it needs; null for one that points to none. */
    public static function reference(string $name): ?string
    {
        return self::ATTRIBUTES[$name][3] ?? null;
    }

    /** The optional module an attribute needs, or null for one every tenant has. */
    public static function module(string $name): ?string
    {
        return self::ATTRIBUTES[$name][4] ?? null;
    }

    /**
     * The attributes a tenant has: the table without those that wait.
     *
     * @param  list<string>  $modules  the optional modules enabled for the tenant
     * @return array<string, Shipped>
     */
    public static function shipped(array $modules = []): array
    {
        return array_diff_key(self::table($modules), array_flip(self::WAITING));
    }
}
