import { formatDate } from '@/lib/format';
import type { Formatting } from '@/lib/format';

/** The dates of a series list in calendar order (FR-SER-009 criterion 4); `YYYY-MM-DD` sorts as text. */
export function sortDates(dates: string[]): string[] {
    return [...dates].sort();
}

/** A calendar date `YYYY-MM-DD` in the tenant's date order; a date has no time zone. */
export function formatDay(date: string, format: Formatting): string {
    return formatDate(Date.parse(`${date}T12:00:00Z`) / 1000, {
        ...format,
        timeZone: 'UTC',
    });
}
