<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * The public holidays, school holidays and print channel dates of the current tenant as calendar day
 * entries (FR-ADM-025, FR-PUB-055, ADR-0067, ADR-0098 item 5). Every change is audited. A method that names an entry that does not exist
 * throws InvalidArgumentException.
 */
interface CalendarDays
{
    public const int LABEL_LENGTH = 100;

    /** The most days one span adds at once (ADR-0067 item 2). */
    public const int SPAN_DAYS = 100;

    /** @return list<CalendarDay> by date, then kind, then label */
    public function all(): array;

    /**
     * The labels of the holidays of the given kinds on the given dates that apply to the tenant or
     * to one of the parishes (ADR-0067 item 3), by date; a date without one is absent.
     *
     * @param  list<string>  $dates  local dates, YYYY-MM-DD
     * @param  list<CalendarDayKind>  $kinds
     * @param  list<int>  $parishes
     * @return array<string, list<string>>
     */
    public function labels(array $dates, array $kinds, array $parishes): array;

    /**
     * The entries of the given kinds on the given dates that apply to the tenant or to one of the
     * parishes, by date, kind and label; print channel dates apply to every parish.
     *
     * @param  list<string>  $dates  local dates, YYYY-MM-DD
     * @param  list<CalendarDayKind>  $kinds
     * @param  list<int>  $parishes
     * @return list<CalendarDay>
     */
    public function on(array $dates, array $kinds, array $parishes): array;

    /**
     * Adds one entry per day from the first to the last date and returns how many, or the problem. A
     * print channel date names its channel and no parish; a holiday names no channel.
     */
    public function add(CalendarDayKind $kind, string $from, string $until, string $label, ?string $colour, ?int $parish, int $account, ?int $printChannel = null): int|CalendarDayProblem;

    public function change(int $entry, string $label, ?string $colour, ?int $parish, int $account): ?CalendarDayProblem;

    /** Removes an entry for good; no booking refers to it. */
    public function remove(int $entry): void;
}
