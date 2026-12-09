<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use App\Platform\Time\Zones;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The values of a booking as they are stored (ADR-0050 items 4 and 5). The limits repeat those of
 * the Bookings contract, which a test holds equal.
 */
final class BookingRules
{
    public const int TITLE_LENGTH = 200;

    public const int SHORT_TITLE_LENGTH = 60;

    public const int TOPIC_LENGTH = 100;

    public const int DESCRIPTION_LENGTH = 20000;

    public const int REMARKS_LENGTH = 5000;

    public const int PARTY_NAME_LENGTH = 200;

    public const int PARTY_CONTACT_LENGTH = 500;

    public const int BLOCK_NOTE_LENGTH = 500;

    public const int ROLE_NOTE_LENGTH = 500;

    public const int SERVICE_NOTE_LENGTH = 2000;

    /** The longest duration a form may give: a year in minutes. */
    public const int DURATION_MINUTES = 527040;

    /** A single-line value: trimmed, inner whitespace joined; null when empty, false when too long. */
    public static function line(string $given, int $limit): string|false|null
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $given));

        return self::limited($value, $limit);
    }

    /** A multi-line value: line breaks as `\n`, trimmed at both ends; null when empty, false when too long. */
    public static function text(string $given, int $limit): string|false|null
    {
        return self::limited(trim(str_replace(["\r\n", "\r"], "\n", $given)), $limit);
    }

    /**
     * The start and end instants of wall times in the zone, or the problem of each field by its name
     * (`start`, `end`, `duration`) as `required`, `invalid_time`, `end_not_after_start`,
     * `invalid_duration` or `duration_mismatch`. A wall time is `Y-m-d H:i` or `Y-m-d\TH:i`.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable}|array<string, string>
     */
    public static function span(string $start, ?string $end, ?int $duration, string $zone): array
    {
        $problems = [];
        $from = self::instant($start, $zone);
        if ($from === null) {
            $problems['start'] = trim($start) === '' ? 'required' : 'invalid_time';
        }
        $endGiven = $end !== null && trim($end) !== '';
        $until = $endGiven ? self::instant($end, $zone) : null;
        if ($endGiven && $until === null) {
            $problems['end'] = 'invalid_time';
        }
        if ($duration !== null && ($duration < 1 || $duration > self::DURATION_MINUTES)) {
            $problems['duration'] = 'invalid_duration';
        }
        if ($from === null || $problems !== []) {
            return $problems;
        }
        $end = $until;
        if ($duration !== null) {
            $byDuration = $from->add(new DateInterval("PT{$duration}M"));
            if ($end !== null && $end->getTimestamp() !== $byDuration->getTimestamp()) {
                return ['duration' => 'duration_mismatch'];
            }
            $end = $byDuration;
        }
        if ($end === null) {
            return ['end' => 'required'];
        }

        return $end > $from ? [$from, $end] : ['end' => 'end_not_after_start'];
    }

    /**
     * A registration deadline as a UTC instant (FR-REG-002, ADR-0104 item 2): a wall time `Y-m-d H:i`,
     * or a date alone for 23:59 that day; null when none is given, false when it is not a time.
     */
    public static function deadline(string $value, string $zone): DateTimeImmutable|false|null
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $value .= ' 23:59';
        }

        return self::instant($value, $zone) ?? false;
    }

    private static function instant(string $wallTime, string $zone): ?DateTimeImmutable
    {
        try {
            return Zones::instant(str_replace('T', ' ', trim($wallTime)).':00', $zone);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Whether an entry is given to the same person twice. Rows without a person never repeat: a
     * role may stay unfilled more than once (ADR-0052 item 2).
     *
     * @param  list<array{int, ?int}>  $pairs  entry and person
     */
    public static function repeats(array $pairs): bool
    {
        $seen = [];
        foreach ($pairs as [$entry, $person]) {
            if ($person === null) {
                continue;
            }
            $pair = [$entry, $person];
            if (in_array($pair, $seen, true)) {
                return true;
            }
            $seen[] = $pair;
        }

        return false;
    }

    /**
     * Whether a booking of the kind and status holds its rooms and equipment: a confirmed event, a
     * rental that is not cancelled and a blocked period do; a planned or cancelled event and a
     * cancelled rental do not (ADR-0054 item 1, ADR-0057 item 4).
     */
    public static function occupies(string $kind, ?string $status): bool
    {
        return $status !== 'cancelled' && ($kind !== 'event' || $status === 'confirmed');
    }

    private static function limited(string $value, int $limit): string|false|null
    {
        if ($value === '') {
            return null;
        }

        return mb_strlen($value) > $limit ? false : $value;
    }
}
