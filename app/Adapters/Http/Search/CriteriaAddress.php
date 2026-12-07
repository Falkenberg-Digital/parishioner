<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

/**
 * The address of the criteria search that asks what a quick search of bookings asked (FR-SRC-031,
 * ADR-0082 item 11): the kinds, one full-text row for the text and one row per chosen filter, all
 * linked by "and", in the parameters of ADR-0078 item 2.
 */
final class CriteriaAddress
{
    private const array KINDS = ['event', 'rental', 'blocked_period'];

    /** The rows a period becomes, relative to today: a booking has ended when its end lies before today. */
    private const array PERIODS = [
        'week' => [['end', 'after', 'today-1'], ['start', 'before', 'today+7']],
        'month' => [['end', 'after', 'today-1'], ['start', 'before', 'today+30']],
        'later' => [['start', 'after', 'today+29']],
        'past' => [['end', 'before', 'today']],
    ];

    private const array RECORDS = [BookingSource::BY_PARISH => 'parishes', BookingSource::BY_ROOM => 'rooms', BookingSource::BY_PERSON => 'involved_persons'];

    /** @param  array<string, string>  $filters  as the address of the quick search names them */
    public function of(string $text, array $filters): string
    {
        $rows = [['full_text', 'contains', $text]];
        array_push($rows, ...self::PERIODS[$filters[BookingSource::BY_PERIOD] ?? ''] ?? []);
        foreach (self::RECORDS as $filter => $attribute) {
            if (isset($filters[$filter])) {
                $rows[] = [$attribute, 'contains_any_of', $filters[$filter]];
            }
        }

        return route('search.advanced', [
            'kinds' => $filters[BookingSource::BY_KIND] ?? implode(',', self::KINDS),
            'c' => array_map(static fn (array $row): array => ['a' => $row[0], 'o' => $row[1], 'l' => 'and', 'v' => [$row[2]]], $rows),
        ], false);
    }
}
