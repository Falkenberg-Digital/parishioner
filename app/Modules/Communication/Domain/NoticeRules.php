<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

/**
 * The rules of change notices on plain values (ADR-0096 items 2 to 4, 6, 8 and 11): which changes
 * notify whom, what a recipient may read of a change, and the limits of the settings.
 */
final class NoticeRules
{
    public const int EMAIL_LENGTH = 254;

    public const int MAX_AGE = 3650;

    /** The kinds of change that notify every recipient. */
    public const array EVERYONE = ['created', 'changed', 'cancelled', 'deleted', 'documents'];

    /** The kind of change that notifies the organizer only (default of OQ-003). */
    public const string ORGANIZER_ONLY = 'approval';

    /** The attributes only a recipient with internal access reads (ADR-0051, ADR-0052). */
    public const array INTERNAL = ['internalRemarks', 'externalPartyContact'];

    /** The attributes that name the persons involved. */
    public const array PERSONS = ['organizer', 'contributors', 'roles', 'services'];

    /** Whether a change of this kind writes notices at all. */
    public static function notifies(string $change): bool
    {
        return in_array($change, self::EVERYONE, true) || $change === self::ORGANIZER_ONLY;
    }

    /**
     * The persons a change is addressed to: those involved after it and those it removed, each once,
     * in the order met; for an approval the organizer only.
     *
     * @param  array{organizer: ?int, contributors: list<int>, roles: list<?int>, services: list<?int>}  $after  the persons of the booking after the change
     * @param  array<string, array{mixed, mixed}>  $changes  the change's attributes, before and after
     * @return list<int>
     */
    public static function recipients(string $change, array $after, array $changes): array
    {
        if ($change === self::ORGANIZER_ONLY) {
            return $after['organizer'] === null ? [] : [$after['organizer']];
        }
        $persons = [$after['organizer'], ...$after['contributors'], ...$after['roles'], ...$after['services']];
        $before = $changes['organizer'][0] ?? null;
        $persons[] = $before;
        foreach (['contributors', 'roles', 'services'] as $key) {
            foreach (is_array($changes[$key][0] ?? null) ? $changes[$key][0] : [] as $entry) {
                $persons[] = is_array($entry) ? ($entry[1] ?? null) : $entry;
            }
        }

        return array_values(array_unique(array_filter($persons, is_int(...))));
    }

    /**
     * The changed attributes one recipient may read, each with its new value (ADR-0096 item 4).
     *
     * @param  array<string, array{mixed, mixed}>  $changes
     * @param  bool  $internal  whether the recipient has internal access to the booking
     * @param  bool  $contactHidden  whether the booking's contact is internal only after the change
     * @return array<string, mixed>
     */
    public static function disclosed(array $changes, bool $internal, bool $contactHidden): array
    {
        $shown = [];
        foreach ($changes as $attribute => [$before, $after]) {
            if (! $internal && in_array($attribute, self::INTERNAL, true)) {
                continue;
            }
            if (! $internal && $contactHidden && in_array($attribute, ['organizer', 'contactInternalOnly'], true)) {
                continue;
            }
            $shown[$attribute] = match ($attribute) {
                // The note of an assignment is internal (ADR-0052 item 8).
                'roles', 'services' => self::assignments($after, $internal),
                'document' => self::document($before, $after, $internal),
                default => $after,
            };
            if ($shown[$attribute] === false) {
                unset($shown[$attribute]);
            }
        }

        return $shown;
    }

    /** Whether an address may receive a digest. */
    public static function email(string $address): bool
    {
        return mb_strlen($address) <= self::EMAIL_LENGTH && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Whether a time of day is `HH:MM`. */
    public static function time(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    /** Whether a maximum age of notices is whole days within the limit. */
    public static function age(int $days): bool
    {
        return $days >= 1 && $days <= self::MAX_AGE;
    }

    /** @return list<array{0: mixed, 1: mixed, 2?: mixed}> each entry and its person, with its note only for an internal recipient */
    private static function assignments(mixed $after, bool $internal): array
    {
        $entries = [];
        foreach (is_array($after) ? $after : [] as $entry) {
            if (is_array($entry)) {
                $entries[] = $internal ? [$entry[0] ?? null, $entry[1] ?? null, $entry[2] ?? null] : [$entry[0] ?? null, $entry[1] ?? null];
            }
        }

        return $entries;
    }

    /**
     * The document a change concerns: its file and whether it was removed; false when its audience
     * is internal and the recipient has no internal access.
     *
     * @return array{file: string, removed: bool}|false
     */
    private static function document(mixed $before, mixed $after, bool $internal): array|false
    {
        $document = is_array($after) ? $after : (is_array($before) ? $before : []);
        if (! $internal && ($document['audience'] ?? null) !== 'external') {
            return false;
        }

        return ['file' => is_string($document['file'] ?? null) ? $document['file'] : '', 'removed' => $after === null];
    }
}
