<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * How a list definition shows its result (ADR-0080 items 1 to 3 and 11): which attributes can be a
 * column, how each is ordered by, and the limits of columns, sort criteria and the colour rule.
 *
 * @phpstan-type Column array{attribute: string, label: ?string, width: ?string}
 * @phpstan-type Sort array{attribute: string, direction: string}
 * @phpstan-type Presentation array{columns: list<Column>, sort: list<Sort>, colour: string}
 */
final class PresentationRules
{
    public const string NO_COLUMN = 'no_column';

    public const string TOO_MANY_COLUMNS = 'too_many_columns';

    public const string UNKNOWN_COLUMN = 'unknown_column';

    public const string COLUMN_LABEL = 'column_label';

    public const string COLUMN_WIDTH = 'column_width';

    public const string NO_SORT = 'no_sort';

    public const string TOO_MANY_SORTS = 'too_many_sorts';

    public const string UNKNOWN_SORT = 'unknown_sort';

    public const string UNKNOWN_COLOUR = 'unknown_colour';

    public const int MAX_COLUMNS = 20;

    public const int MAX_LABEL = 60;

    public const int MAX_SORTS = 3;

    public const array WIDTHS = ['narrow', 'medium', 'wide'];

    public const array DIRECTIONS = ['asc', 'desc'];

    public const array DEFAULT_COLUMNS = ['start', 'title', 'booking_kind', 'status', 'rooms', 'parishes'];

    public const string DEFAULT_SORT = 'start';

    public const string DEFAULT_COLOUR = 'default';

    /** Ordered by the stored value. */
    public const string BY_VALUE = 'value';

    /** Ordered by the position of the value in the set the platform declares. */
    public const string BY_DECLARATION = 'declaration';

    /** Ordered by the names of the records, which the caller ranks. */
    public const string BY_NAME = 'name';

    /**
     * The attributes that can be a column, each with the way it is ordered by, or null when it has
     * no single value to order by.
     */
    private const array COLUMNS = [
        'start' => self::BY_VALUE,
        'end' => self::BY_VALUE,
        'duration' => self::BY_VALUE,
        'weekday_of_start' => null,
        'booking_kind' => self::BY_DECLARATION,
        'status' => self::BY_DECLARATION,
        'title' => self::BY_VALUE,
        'short_title' => self::BY_VALUE,
        'topic' => self::BY_VALUE,
        'description' => self::BY_VALUE,
        'internal_remarks' => self::BY_VALUE,
        'organizer' => self::BY_NAME,
        'internal_contact_only' => self::BY_VALUE,
        'contributors' => self::BY_NAME,
        'involved_persons' => null,
        'assigned_role' => self::BY_NAME,
        'role_assignment' => null,
        'service_kind' => self::BY_NAME,
        'service_responsible' => self::BY_NAME,
        // Derived for each reader from the absences they may read (ADR-0095 item 1).
        'assigned_person_absent' => null,
        'parishes' => self::BY_NAME,
        'buildings' => self::BY_NAME,
        'rooms' => self::BY_NAME,
        'room_groups' => self::BY_NAME,
        'room_approval_state' => self::BY_DECLARATION,
        'room_conflict' => null,
        'equipment' => self::BY_NAME,
        'equipment_approval_state' => self::BY_DECLARATION,
        'equipment_conflict' => null,
        'rental_status' => self::BY_NAME,
        'renter' => self::BY_NAME,
        'registration_deadline' => self::BY_VALUE,
        'registration_person' => self::BY_NAME,
        'blocked_reason' => self::BY_NAME,
        'notice_board' => self::BY_VALUE,
        'local_press' => self::BY_VALUE,
        'publication_areas' => self::BY_NAME,
        'print_channel' => self::BY_NAME,
        'advertising_channel' => self::BY_NAME,
        'web_publication' => self::BY_DECLARATION,
        'document_type' => self::BY_DECLARATION,
        'series' => self::BY_NAME,
        'occurrence_position' => null,
        'created_by' => self::BY_NAME,
        'created_at' => self::BY_VALUE,
        'last_changed_by' => self::BY_NAME,
        'last_changed_at' => self::BY_VALUE,
    ];

    /** The attributes a booking can be coloured by (FR-LST-017). */
    public const array COLOURS = ['booking_kind', 'status', 'weekday_of_start', 'duration', 'start_date_holiday', 'parishes', 'buildings', 'rooms', 'room_groups', 'room_conflict', 'series', 'publication_areas', 'organizer', 'role_assignment', 'equipment', 'equipment_conflict'];

    /** @return list<string> the attributes that can be a column, in the order of the table */
    public static function columns(): array
    {
        return array_keys(self::COLUMNS);
    }

    /**
     * Whether an account may keep these columns as its own of a list (FR-LST-063): at least one,
     * at most as many as a list may have, each an attribute that can be a column, none twice.
     *
     * @param  array<array-key, mixed>  $columns
     */
    public static function chosen(array $columns): bool
    {
        if ($columns === [] || count($columns) > self::MAX_COLUMNS || ! array_is_list($columns)) {
            return false;
        }
        foreach ($columns as $column) {
            if (! is_string($column) || ! array_key_exists($column, self::COLUMNS)) {
                return false;
            }
        }

        return count(array_unique($columns)) === count($columns);
    }

    /** How bookings are ordered by an attribute, or null when they cannot be. */
    public static function order(string $attribute): ?string
    {
        return self::COLUMNS[$attribute] ?? null;
    }

    /**
     * What is wrong with the presentation of a definition; none when it is valid.
     *
     * @param  Presentation  $presentation
     * @param  ?list<string>  $offered  the attributes the tenant offers, of which a column names one that can be a column; null for a stored definition, whose columns are judged when it is shown
     * @return list<string>
     */
    public static function problems(array $presentation, ?array $offered = null): array
    {
        $sorted = array_column($presentation['sort'], 'attribute');
        $faults = [
            self::NO_COLUMN => $presentation['columns'] === [],
            self::TOO_MANY_COLUMNS => count($presentation['columns']) > self::MAX_COLUMNS,
            self::UNKNOWN_COLUMN => $offered !== null && array_diff(array_column($presentation['columns'], 'attribute'), array_intersect(self::columns(), $offered)) !== [],
            self::COLUMN_LABEL => array_filter($presentation['columns'], static fn (array $column): bool => $column['label'] !== null && (trim($column['label']) === '' || mb_strlen($column['label']) > self::MAX_LABEL)) !== [],
            self::COLUMN_WIDTH => array_filter($presentation['columns'], static fn (array $column): bool => $column['width'] !== null && ! in_array($column['width'], self::WIDTHS, true)) !== [],
            self::NO_SORT => $presentation['sort'] === [],
            self::TOO_MANY_SORTS => count($presentation['sort']) > self::MAX_SORTS,
            self::UNKNOWN_SORT => array_filter($sorted, static fn (string $attribute): bool => self::order($attribute) === null) !== []
                || count(array_unique($sorted)) !== count($sorted)
                || array_diff(array_column($presentation['sort'], 'direction'), self::DIRECTIONS) !== [],
            self::UNKNOWN_COLOUR => $presentation['colour'] !== self::DEFAULT_COLOUR && ! in_array($presentation['colour'], self::COLOURS, true),
        ];

        return array_keys(array_filter($faults));
    }
}
