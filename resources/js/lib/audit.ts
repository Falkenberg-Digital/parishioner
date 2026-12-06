/** One value of an audit record as it changed: what it was and what it became, as text. */
export type AuditChange = {
    key: string;
    before: string | null;
    after: string | null;
};

type Values = Record<string, unknown> | null;

function text(value: unknown): string | null {
    if (value === undefined || value === null) {
        return null;
    }

    return typeof value === 'string' ? value : JSON.stringify(value);
}

/** The values of a record side by side, one line per key that either side holds, in key order. */
export function auditChanges(before: Values, after: Values): AuditChange[] {
    const keys = [
        ...new Set([...Object.keys(before ?? {}), ...Object.keys(after ?? {})]),
    ].sort();

    return keys.map((key) => ({
        key,
        before: text(before?.[key]),
        after: text(after?.[key]),
    }));
}

/** The browser's own time zone. */
function browserZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
}

/** The calendar fields of an instant in a time zone, as numbers. */
function fieldsIn(
    milliseconds: number,
    timeZone: string,
): { year: number; month: number; day: number; hour: number; minute: number } {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone,
        hourCycle: 'h23',
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
        hour: 'numeric',
        minute: 'numeric',
    }).formatToParts(new Date(milliseconds));
    const field = (type: string) =>
        Number(parts.find((part) => part.type === type)?.value);

    return {
        year: field('year'),
        month: field('month'),
        day: field('day'),
        hour: field('hour'),
        minute: field('minute'),
    };
}

/** The first instant, in seconds, of a calendar day (`YYYY-MM-DD`) in a time zone. */
function dayStart(day: string, offset: number, timeZone: string): number {
    const [year, month, date] = day.split('-').map(Number);
    const wanted = Date.UTC(year, month - 1, date + offset);
    let guess = wanted;

    // Twice, so that a guess on the other side of a clock change settles.
    for (let round = 0; round < 2; round++) {
        const seen = fieldsIn(guess, timeZone);
        const shown = Date.UTC(
            seen.year,
            seen.month - 1,
            seen.day,
            seen.hour,
            seen.minute,
        );
        guess += wanted - shown;
    }

    return Math.floor(guess / 1000);
}

/**
 * The instants that bound a span of whole days, by default in the browser's time zone: from the
 * start of the first day to the start of the day after the last (an empty day leaves that side
 * open).
 */
export function daySpan(
    from: string,
    until: string,
    timeZone: string = browserZone(),
): { from: number | null; until: number | null } {
    return {
        from: from === '' ? null : dayStart(from, 0, timeZone),
        until: until === '' ? null : dayStart(until, 1, timeZone),
    };
}

/** The day (`YYYY-MM-DD`) of an instant, moved by `offset` days, as a date field shows it. */
export function dayOf(
    seconds: number | null,
    offset = 0,
    timeZone: string = browserZone(),
): string {
    if (seconds === null) {
        return '';
    }
    const seen = fieldsIn(seconds * 1000, timeZone);
    const day = new Date(
        Date.UTC(seen.year, seen.month - 1, seen.day + offset),
    );

    return day.toISOString().slice(0, 10);
}
