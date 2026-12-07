<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The value colours of a tenant (ADR-0088, ADR-0080 item 11): eight design tokens, numbered 1 to 8,
 * that reach the contrast rule in both themes. An administrator may assign one to a value of an
 * attribute; the other values take, in their order, the colours that no assigned value uses.
 */
final class ColourPalette
{
    /** The number of value colours, `--value-1` to `--value-8`; 0 is the neutral one of an empty value. */
    public const int TOKENS = 8;

    /** The attribute of the booking kinds, the default colour rule (ADR-0081). */
    public const string BOOKING_KIND = 'booking_kind';

    /** The attribute of the kinds of calendar day entry (FR-CAL-009). */
    public const string CALENDAR_DAY = 'calendar_day';

    /**
     * The colour of each value.
     *
     * @param  list<int|string>  $ordered  the values of the attribute, in their order
     * @param  array<int|string, int>  $assigned  the colours an administrator assigned, by value
     * @param  list<int>  $excluded  colours the automatic values do not take, such as those of the booking kinds
     * @return array<int|string, int>
     */
    public static function tokens(array $ordered, array $assigned, array $excluded = []): array
    {
        $values = array_flip(array_map('strval', $ordered));
        $kept = array_filter($assigned, static fn (int|string $value): bool => isset($values[(string) $value]), ARRAY_FILTER_USE_KEY);
        $free = array_values(array_diff(range(1, self::TOKENS), $kept, $excluded));
        if ($free === []) {
            $free = range(1, self::TOKENS);
        }
        $tokens = [];
        $next = 0;
        foreach ($ordered as $value) {
            if (isset($kept[$value])) {
                $tokens[$value] = $kept[$value];

                continue;
            }
            $tokens[$value] = $free[$next % count($free)];
            $next++;
        }

        return $tokens;
    }

    /**
     * Why the assigned colours of an attribute may not be saved, or null when they may.
     *
     * @param  array<int|string, int>  $assigned
     * @param  list<int>  $forbidden  colours the attribute may not take, such as those of the booking kinds
     */
    public static function problem(array $assigned, array $forbidden = []): ?ColourProblem
    {
        foreach ($assigned as $token) {
            if ($token < 1 || $token > self::TOKENS) {
                return ColourProblem::Unknown;
            }
        }
        if (count(array_unique($assigned)) !== count($assigned)) {
            return ColourProblem::SameColour;
        }
        if (array_intersect($assigned, $forbidden) !== []) {
            return ColourProblem::BookingKind;
        }

        return null;
    }
}
