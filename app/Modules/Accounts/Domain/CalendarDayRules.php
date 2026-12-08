<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

use DateTimeImmutable;

/**
 * The values of a calendar day entry (ADR-0067 items 1 and 2): a label of 1 to 100 characters, an
 * optional colour as #rrggbb, and a span of at most 100 local dates.
 */
final class CalendarDayRules
{
    public const int LABEL_LENGTH = 100;

    public const int SPAN_DAYS = 100;

    /** The kinds a tenant maintains (ADR-0067 item 1, ADR-0098 item 5). */
    public const array KINDS = ['public_holiday', 'school_holiday', 'print_submission_deadline', 'print_issue_date', 'print_validity_date'];

    /** The kinds that belong to a print channel. */
    public const array PRINT_KINDS = ['print_submission_deadline', 'print_issue_date', 'print_validity_date'];

    /** Whether the channel and the parish fit the kind: a print channel date has its channel and no parish, a holiday no channel. */
    public static function scoped(string $kind, ?int $parish, ?int $channel): bool
    {
        return in_array($kind, self::PRINT_KINDS, true) ? $channel !== null && $parish === null : $channel === null;
    }

    /** The label as stored, or null when it is empty or too long. */
    public static function label(string $given): ?string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $label !== '' && mb_strlen($label) <= self::LABEL_LENGTH ? $label : null;
    }

    /** The colour as stored in lower case, null for none, or false when it is no #rrggbb value. */
    public static function colour(?string $given): string|false|null
    {
        $colour = strtolower(trim($given ?? ''));
        if ($colour === '') {
            return null;
        }

        return preg_match('/^#[0-9a-f]{6}$/', $colour) === 1 ? $colour : false;
    }

    /**
     * Every local date from the first to the last, or the name of the problem: `invalid_date`,
     * `end_before_start` or `too_many_days`.
     *
     * @return list<string>|string
     */
    public static function span(string $from, string $until): array|string
    {
        $first = self::date($from);
        $last = self::date($until);
        if ($first === null || $last === null) {
            return 'invalid_date';
        }
        if ($last < $first) {
            return 'end_before_start';
        }
        if ($first->diff($last)->days >= self::SPAN_DAYS) {
            return 'too_many_days';
        }
        $days = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
