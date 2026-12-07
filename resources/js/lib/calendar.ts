// The geometry of the calendar (ADR-0085 items 9 and 11): which days a booking occupies, and where
// its blocks stand in a grid of half-hour rows, so that overlapping blocks never share a column and
// every booking is placed exactly once. Times are the tenant's local wall times as the server sends
// them; nothing here reads a clock or a zone.
import type { Colour } from '@/lib/results';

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
