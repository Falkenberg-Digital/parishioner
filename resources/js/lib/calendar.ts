// The geometry of the calendar (ADR-0085 items 9 and 11): which days a booking occupies, and where
// its blocks stand in a grid of half-hour rows, so that overlapping blocks never share a column and
// every booking is placed exactly once. Times are the tenant's local wall times as the server sends
// them; nothing here reads a clock or a zone.
import type { Colour } from '@/lib/results';
import {
    day as dayRoute,
    month as monthRoute,
    week as weekRoute,
    year as yearRoute,
} from '@/routes/calendar';

/** The rows of half an hour in a day. */
export const ROWS = 48;

/** An instant as the calendar places it: its local day, its wall-clock minute, the instant in seconds, and the offset where the wall time occurs twice. */
export type Moment = {
    day: string;
    minute: number;
    at: number;
    offset: string | null;
};

/** A booking as a calendar view receives it. */
export type CalendarBooking = {
    id: number;
    title: string;
    kind: string;
    status: string | null;
    cancelled: boolean;
    start: Moment;
    end: Moment;
    rooms: string[];
    equipment: boolean;
    /** The keys of the rooms and pieces of equipment it occupies, `room:{id}` and `equipment:{id}`. */
    resources: string[];
    /** The reason of a blocked period. */
    reason?: string | null;
    colour: Colour | null;
    mine: boolean;
    roomApproval: string | null;
    equipmentApproval: string | null;
};

/** A block of a booking in one day: its rows from `top` up to `bottom`, and its column of `columns`. */
export type Block = {
    booking: CalendarBooking;
    day: number;
    top: number;
    bottom: number;
    column: number;
    columns: number;
    /** Whether the booking began on an earlier day, or goes on after this one. */
    before: boolean;
    after: boolean;
};

/** A booking over several days drawn as one bar above the grid, from its first to its last day of the week, in a lane of the band. */
export type Bar = {
    booking: CalendarBooking;
    first: number;
    last: number;
    lane: number;
    before: boolean;
    after: boolean;
};

/** The last day a booking occupies: one that ends at midnight does not occupy the day it ends on. */
export function lastDay(
    booking: Pick<CalendarBooking, 'start' | 'end'>,
): string {
    if (booking.end.minute === 0 && booking.end.day > booking.start.day) {
        return previousDay(booking.end.day);
    }

    return booking.end.day;
}

/** The day before a local day `YYYY-MM-DD`. */
export function previousDay(day: string): string {
    const date = new Date(`${day}T12:00:00Z`);
    date.setUTCDate(date.getUTCDate() - 1);

    return date.toISOString().slice(0, 10);
}

/** The day after a local day `YYYY-MM-DD`. */
export function nextDay(day: string): string {
    const date = new Date(`${day}T12:00:00Z`);
    date.setUTCDate(date.getUTCDate() + 1);

    return date.toISOString().slice(0, 10);
}

/** The positions in `days` of the days a booking occupies. */
export function occupied(
    booking: Pick<CalendarBooking, 'start' | 'end'>,
    days: string[],
): number[] {
    const last = lastDay(booking);

    return days.flatMap((day, index) =>
        day >= booking.start.day && day <= last ? [index] : [],
    );
}

/** Whether a booking occupies more than one day. */
export function spansDays(
    booking: Pick<CalendarBooking, 'start' | 'end'>,
): boolean {
    return lastDay(booking) > booking.start.day;
}

/**
 * The bookings of a week laid out: with `split` every booking is a block in each day it occupies;
 * without it a booking over several days is one bar in the band above the grid.
 */
export function layoutWeek(
    bookings: CalendarBooking[],
    days: string[],
    split: boolean,
): { blocks: Block[]; bars: Bar[]; lanes: number } {
    const parts: Omit<Block, 'column' | 'columns'>[] = [];
    const banded: CalendarBooking[] = [];
    for (const booking of bookings) {
        const shown = occupied(booking, days);
        if (shown.length === 0) {
            continue;
        }
        if (!split && spansDays(booking)) {
            banded.push(booking);
            continue;
        }
        const last = lastDay(booking);
        for (const day of shown) {
            const first = days[day] === booking.start.day;
            const final = days[day] === last;
            const top = first ? Math.floor(booking.start.minute / 30) : 0;
            const ends =
                final && days[day] === booking.end.day
                    ? Math.ceil(booking.end.minute / 30)
                    : ROWS;
            parts.push({
                booking,
                day,
                top: Math.min(top, ROWS - 1),
                // A booking that takes no time still takes a row.
                bottom: Math.max(ends, top + 1),
                before: !first,
                after: !final,
            });
        }
    }
    const { bars, lanes } = band(banded, days);

    return { blocks: columns(parts), bars, lanes };
}

/** Columns for the blocks of each day: a block takes the first column free at its top, and a group of overlapping blocks shares the width of its widest moment. */
function columns(parts: Omit<Block, 'column' | 'columns'>[]): Block[] {
    const placed: Block[] = [];
    const byDay = new Map<number, Omit<Block, 'column' | 'columns'>[]>();
    for (const part of parts) {
        byDay.set(part.day, [...(byDay.get(part.day) ?? []), part]);
    }
    for (const day of [...byDay.keys()].sort((a, b) => a - b)) {
        const ordered = [...(byDay.get(day) ?? [])].sort(
            (a, b) =>
                a.top - b.top ||
                b.bottom - a.bottom ||
                a.booking.id - b.booking.id,
        );
        let group: Block[] = [];
        let groupEnd = -1;
        const close = () => {
            const width = Math.max(
                1,
                ...group.map((block) => block.column + 1),
            );
            for (const block of group) {
                block.columns = width;
            }
            placed.push(...group);
            group = [];
        };
        for (const part of ordered) {
            if (part.top >= groupEnd && group.length > 0) {
                close();
            }
            const ends: number[] = [];
            for (const block of group) {
                ends[block.column] = Math.max(
                    ends[block.column] ?? 0,
                    block.bottom,
                );
            }
            let column = 0;
            while ((ends[column] ?? 0) > part.top) {
                column++;
            }
            group.push({ ...part, column, columns: 1 });
            groupEnd = Math.max(groupEnd, part.bottom);
        }
        if (group.length > 0) {
            close();
        }
    }

    return placed;
}

/**
 * The bookings of a month row laid out as bars (FR-CAL-025, FR-CAL-034): every booking that
 * occupies a day of the period is one bar from its first to its last day there, in the first lane
 * free over all its days, so that no bar hides another.
 */
export function layoutBars(
    bookings: CalendarBooking[],
    days: string[],
): { bars: Bar[]; lanes: number } {
    return band(
        bookings.filter((booking) => occupied(booking, days).length > 0),
        days,
    );
}

/** Lanes for the bars of bookings over several days: a bar takes the first lane free over all its days. */
function band(
    bookings: CalendarBooking[],
    days: string[],
): { bars: Bar[]; lanes: number } {
    const ordered = [...bookings].sort(
        (a, b) =>
            (a.start.day < b.start.day
                ? -1
                : a.start.day > b.start.day
                  ? 1
                  : 0) ||
            a.start.minute - b.start.minute ||
            a.id - b.id,
    );
    const taken: number[][] = [];
    const bars: Bar[] = [];
    for (const booking of ordered) {
        const shown = occupied(booking, days);
        const first = shown[0];
        const last = shown[shown.length - 1];
        let lane = 0;
        while ((taken[lane] ?? []).some((day) => day >= first && day <= last)) {
            lane++;
        }
        taken[lane] = [...(taken[lane] ?? []), ...shown];
        bars.push({
            booking,
            first,
            last,
            lane,
            before: booking.start.day < days[first],
            after: lastDay(booking) > days[last],
        });
    }

    return { bars, lanes: taken.length };
}

/** The view state of a calendar address, by parameter, as the server wrote it: defaults are absent. */
export type CalendarQuery = Record<string, string>;

/**
 * The query of a calendar address with some parameters changed: an empty or null value, or one
 * equal to its default, leaves the parameter out (ADR-0085 item 2). The parameters are sorted by name.
 */
export function withChanges(
    query: CalendarQuery,
    changes: Record<string, string | null>,
): CalendarQuery {
    const defaults: Record<string, string> = {
        cancelled: '0',
        split: '1',
        own: '0',
        approvals: '0',
        dedupe: '1',
        days: 'public_holiday,school_holiday',
        titles: '1',
        by: 'list',
        mode: 'calendar',
        threshold: '3',
        labels: '0',
    };
    const next: CalendarQuery = { ...query };
    for (const [key, value] of Object.entries(changes)) {
        if (value === null || value === '' || defaults[key] === value) {
            delete next[key];
        } else {
            next[key] = value;
        }
    }

    // The parameters in the order the server writes them back, so that one state has one address.
    return Object.fromEntries(
        Object.entries(next).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)),
    );
}

/** A wall-clock minute of the day as `HH:MM`. */
export function wallTime(minute: number): string {
    const hours = Math.floor(minute / 60);

    return `${String(hours).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
}

/** The address of a calendar view with a query (ADR-0085 item 1). */
export function calendarAddress(view: string, query: CalendarQuery): string {
    const routes: Record<string, typeof weekRoute> = {
        week: weekRoute,
        month: monthRoute,
        day: dayRoute,
        year: yearRoute,
    };

    return (routes[view] ?? weekRoute)({ query }).url;
}

/** The lists of the rows of the month view after the first, as the address holds them. */
export function rowLists(query: CalendarQuery): string[] {
    return (query.rows ?? '').split(',').filter((list) => list !== '');
}

/** The row numbers of the month view that are hidden. */
export function hiddenRows(query: CalendarQuery): number[] {
    return (query.hidden ?? '')
        .split(',')
        .filter((number) => number !== '')
        .map(Number);
}

function withRows(
    query: CalendarQuery,
    rows: string[],
    hidden: number[],
): CalendarQuery {
    return withChanges(query, {
        rows: rows.join(','),
        hidden: [...new Set(hidden)].sort((a, b) => a - b).join(','),
    });
}

/** The query with a row of the month view added at the end, showing a list (FR-CAL-026). */
export function withRowAdded(
    query: CalendarQuery,
    list: string,
): CalendarQuery {
    return withRows(query, [...rowLists(query), list], hiddenRows(query));
}

/** The query with the list of one row changed (FR-CAL-027); row 1 holds the list of the address. */
export function withRowList(
    query: CalendarQuery,
    row: number,
    list: string,
): CalendarQuery {
    if (row === 1) {
        return withChanges(query, { list });
    }

    return withRows(
        query,
        rowLists(query).map((held, index) => (index === row - 2 ? list : held)),
        hiddenRows(query),
    );
}

/** The query with a row after the first removed; the rows after it move up, hidden ones too. */
export function withRowRemoved(
    query: CalendarQuery,
    row: number,
): CalendarQuery {
    return withRows(
        query,
        rowLists(query).filter((_, index) => index !== row - 2),
        hiddenRows(query)
            .filter((number) => number !== row)
            .map((number) => (number > row ? number - 1 : number)),
    );
}

/** The query with a row hidden or shown again (FR-CAL-028). */
export function withRowHidden(
    query: CalendarQuery,
    row: number,
    hidden: boolean,
): CalendarQuery {
    const others = hiddenRows(query).filter((number) => number !== row);

    return withRows(query, rowLists(query), hidden ? [...others, row] : others);
}

/**
 * The bookings of one day laid out in one column per resource (FR-CAL-049): a booking stands in the
 * column of every resource it occupies, and overlapping bookings of one resource never share a
 * sub-column, so that a double booking shows as blocks side by side (FR-CAL-053).
 */
export function layoutDay(
    bookings: CalendarBooking[],
    resources: string[],
    day: string,
): Block[] {
    return resources.flatMap((resource, index) =>
        layoutWeek(
            bookings.filter((booking) => booking.resources.includes(resource)),
            [day],
            true,
        ).blocks.map((block) => ({ ...block, day: index })),
    );
}

/** A run of half-hour rows, from `top` up to `bottom`. */
export type Rows = { top: number; bottom: number };

/** The rows of a span of wall-clock minutes of a day: every row it touches. */
export function rowsOf(from: number, to: number): Rows {
    return {
        top: Math.floor(from / 30),
        bottom: Math.max(Math.ceil(to / 30), Math.floor(from / 30) + 1),
    };
}

/** The free runs of a day's rows: those no taken run touches, merged (FR-CAL-054). */
export function freeRuns(taken: Rows[]): Rows[] {
    const busy = Array.from({ length: ROWS }, () => false);
    for (const run of taken) {
        for (
            let row = Math.max(0, run.top);
            row < Math.min(ROWS, run.bottom);
            row++
        ) {
            busy[row] = true;
        }
    }
    const runs: Rows[] = [];
    for (let row = 0; row < ROWS; row++) {
        if (busy[row]) {
            continue;
        }
        const last = runs[runs.length - 1];
        if (last !== undefined && last.bottom === row) {
            last.bottom = row + 1;
        } else {
            runs.push({ top: row, bottom: row + 1 });
        }
    }

    return runs;
}

/** The start and end of a run of rows of a day as `YYYY-MM-DDTHH:MM`, the form of a new booking. */
export function slotTimes(
    day: string,
    run: Rows,
): { start: string; end: string } {
    const at = (row: number) =>
        row >= ROWS ? `${nextDay(day)}T00:00` : `${day}T${wallTime(row * 30)}`;

    return { start: at(run.top), end: at(run.bottom) };
}

/** The months of a year in the year view (FR-CAL-012): thirty-one positions each, null where the month has no such day. */
export function yearMonths(
    year: number,
): { month: number; positions: (string | null)[] }[] {
    return Array.from({ length: 12 }, (_, index) => {
        const month = index + 1;
        const length = new Date(Date.UTC(year, month, 0)).getUTCDate();
        const prefix = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`;

        return {
            month,
            positions: Array.from({ length: 31 }, (_, day) =>
                day < length
                    ? `${prefix}-${String(day + 1).padStart(2, '0')}`
                    : null,
            ),
        };
    });
}

/** What the year view tells of a day: the bookings that occupy it, in order of start, and how many start on it. */
export type DayTally = {
    occupy: number;
    start: number;
    bookings: CalendarBooking[];
};

/** The tally of each day of `days` that has bookings (FR-CAL-015, default of OQ-050). */
export function tallyYear(
    bookings: CalendarBooking[],
    days: string[],
): Record<string, DayTally> {
    const tally: Record<string, DayTally> = {};
    const ordered = [...bookings].sort(
        (a, b) => a.start.at - b.start.at || a.id - b.id,
    );
    for (const booking of ordered) {
        for (const index of occupied(booking, days)) {
            const day = days[index];
            const entry = (tally[day] ??= {
                occupy: 0,
                start: 0,
                bookings: [],
            });
            entry.occupy += 1;
            entry.bookings.push(booking);
            if (booking.start.day === day) {
                entry.start += 1;
            }
        }
    }

    return tally;
}

/** The shade of a day in the heat map (FR-CAL-014): highlighted when at least `threshold` bookings start on it. */
export function heatOf(
    tally: DayTally | undefined,
    threshold: number,
): 'empty' | 'normal' | 'high' {
    if (tally === undefined || tally.occupy === 0) {
        return 'empty';
    }

    return tally.start >= threshold ? 'high' : 'normal';
}

/** The absence types of each day of `days` on which a member of a shown staff group is absent (FR-CAL-018), each type once. */
export function absenceDays(
    rows: { entries: { type: string; first: string; last: string }[] }[],
    days: string[],
): Record<string, string[]> {
    const marks: Record<string, string[]> = {};
    for (const entry of rows.flatMap((row) => row.entries)) {
        for (const day of days) {
            if (day >= entry.first && day <= entry.last) {
                const types = (marks[day] ??= []);
                if (!types.includes(entry.type)) {
                    types.push(entry.type);
                }
            }
        }
    }

    return marks;
}

/**
 * What a printed view covers, its list and its parish (FR-CAL-022), since the controls that say so
 * on screen are left out on paper. A list that cannot be shown and a parish not offered read as
 * such.
 */
export function printScope(
    translate: (
        key: string,
        replacements?: Record<string, string | number>,
    ) => string,
    list: string | null,
    parishes: { value: number; label: string }[],
    parish: number | null,
): string {
    const named = parishes.find((offered) => offered.value === parish);

    return translate('calendar.print.scope', {
        list: list ?? translate('calendar.list.unknown'),
        parish: named?.label ?? translate('calendar.parish.all'),
    });
}
