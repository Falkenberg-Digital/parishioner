<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * What a booking change event says changed (ADR-0059 item 4): each changed column and link by its
 * name in the booking draft, as `[before, after]`; ids as integers, flags as booleans, instants in
 * ISO 8601 UTC.
 */
final class ChangeRules
{
    /** The columns of a booking by their names in the draft. */
    public const array ATTRIBUTES = [
        'title' => 'title',
        'short_title' => 'shortTitle',
        'topic' => 'topic',
        'description' => 'description',
        'internal_remarks' => 'internalRemarks',
        'starts_at' => 'start',
        'ends_at' => 'end',
        'status' => 'status',
        'organizer_person_id' => 'organizer',
        'contact_internal_only' => 'contactInternalOnly',
        'rental_status_id' => 'rentalStatus',
        'renter_person_id' => 'renter',
        'external_party_name' => 'externalPartyName',
        'external_party_contact' => 'externalPartyContact',
        'block_reason_id' => 'blockReason',
        'block_note' => 'blockNote',
        'publish_website' => 'publishWebsite',
        'publish_local_press' => 'publishLocalPress',
        'publish_notice_board' => 'publishNoticeBoard',
        'registration_deadline_at' => 'registrationDeadline',
        'registration_person_id' => 'registrationPerson',
    ];

    /** The approval columns of a booking by their names in a change event. */
    public const array APPROVALS = ['rooms' => 'roomApproval', 'equipment' => 'equipmentApproval'];

    /**
     * The changes of a save: the changed columns as stored before and as saved, and every link whose
     * list differs. A column outside the booking's attributes is left out.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $changed
     * @param  array<string, list<mixed>>  $before
     * @param  array<string, list<mixed>>  $after
     * @return array<string, array{mixed, mixed}>
     */
    public static function changes(array $stored, array $changed, array $before, array $after): array
    {
        $changes = [];
        foreach ($changed as $column => $value) {
            if (array_key_exists($column, self::ATTRIBUTES)) {
                $changes[self::ATTRIBUTES[$column]] = [self::value($column, $stored[$column] ?? null), self::value($column, $value)];
            }
        }
        foreach ($after as $key => $links) {
            if (($before[$key] ?? []) !== $links) {
                $changes[$key] = [$before[$key] ?? [], $links];
            }
        }

        return self::effective($changes);
    }

    /**
     * The approval groups whose state differs, by their names in a change event.
     *
     * @param  array<string, string>  $before  state by group, `rooms` and `equipment`
     * @param  array<string, string>  $after
     * @return array<string, array{mixed, mixed}>
     */
    public static function approvals(array $before, array $after): array
    {
        $changes = [];
        foreach (self::APPROVALS as $group => $attribute) {
            $changes[$attribute] = [$before[$group] ?? null, $after[$group] ?? null];
        }

        return self::effective($changes);
    }

    /**
     * The pairs whose two values differ.
     *
     * @param  array<string, array{mixed, mixed}>  $changes
     * @return array<string, array{mixed, mixed}>
     */
    public static function effective(array $changes): array
    {
        return array_filter($changes, static fn (array $pair): bool => $pair[0] !== $pair[1]);
    }

    /** A column's value as a change event carries it. */
    public static function value(string $column, mixed $value): mixed
    {
        return match (true) {
            $value === null => null,
            str_ends_with($column, '_id') => is_numeric($value) ? (int) $value : throw new InvalidArgumentException("{$column} is not an id."),
            $column === 'contact_internal_only' || str_starts_with($column, 'publish_') => (bool) $value,
            str_ends_with($column, '_at') => self::instant($value),
            default => $value,
        };
    }

    private static function instant(mixed $value): string
    {
        $instant = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', is_string($value) ? $value : '', new DateTimeZone('UTC'));

        return $instant === false ? throw new InvalidArgumentException('A stored time is not readable.') : $instant->format('Y-m-d\TH:i:s\Z');
    }
}
