<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The approval of the rooms or of the equipment of a booking (ADR-0056 items 2, 3 and 5), on plain
 * values: whether it is needed, the state a decision records, and what a save does to it.
 */
final class ApprovalRules
{
    public const string APPROVED = 'approved';

    public const string APPROVED_WITH_CONFLICT = 'approved_with_conflict';

    public const string APPROVED_WITH_TIGHT_TURNAROUND = 'approved_with_tight_turnaround';

    public const string NOT_APPROVED = 'not_approved';

    public const string NOT_REQUIRED = 'not_required';

    /** A save changed the span or the resources of the group. */
    public const string RESET = 'reset';

    /** A save changed whether the group needs approval. */
    public const string REQUIREMENT = 'requirement';

    /** The changes of a save that reset each group (OQ-028 a). */
    private const array RESETS = ['rooms' => ['start', 'end', 'rooms'], 'equipment' => ['start', 'end', 'equipment']];

    /**
     * Whether a group needs approval: a resource of it needs approval, and the booking is not a
     * blocked period.
     *
     * @param  list<bool>  $required  whether each resource of the group needs approval
     */
    public static function needed(bool $blocked, array $required): bool
    {
        return ! $blocked && in_array(true, $required, true);
    }

    /** The state of a group of a new booking. */
    public static function initial(bool $needed): string
    {
        return $needed ? self::NOT_APPROVED : self::NOT_REQUIRED;
    }

    /** The state a decision records, given the soft conflicts and tight turnarounds of the group. */
    public static function decided(bool $approve, bool $soft, bool $tight): string
    {
        return match (true) {
            ! $approve => self::NOT_APPROVED,
            $soft => self::APPROVED_WITH_CONFLICT,
            $tight => self::APPROVED_WITH_TIGHT_TURNAROUND,
            default => self::APPROVED,
        };
    }

    /**
     * The new state of a group after a save and its cause, or null when it stays.
     *
     * @param  bool  $touched  the save changed the span or the resources of the group
     * @return array{string, string}|null
     */
    public static function follow(string $current, bool $needed, bool $touched): ?array
    {
        if (! $needed) {
            return $current === self::NOT_REQUIRED ? null : [self::NOT_REQUIRED, self::REQUIREMENT];
        }
        if ($current === self::NOT_REQUIRED) {
            return [self::NOT_APPROVED, self::REQUIREMENT];
        }

        return $touched && $current !== self::NOT_APPROVED ? [self::NOT_APPROVED, self::RESET] : null;
    }

    /**
     * The changes of a save that reset the group, in the order given.
     *
     * @param  list<string>  $changes  the fields a save changed
     * @return list<string>
     */
    public static function touched(string $group, array $changes): array
    {
        return array_values(array_intersect($changes, self::RESETS[$group] ?? []));
    }
}
