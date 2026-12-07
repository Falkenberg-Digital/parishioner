import fc from 'fast-check';
import { describe, expect, it } from 'vitest';
import { layoutWeek, occupied, ROWS } from './calendar';
import type { CalendarBooking } from './calendar';

const days = [
    '2026-12-07',
    '2026-12-08',
    '2026-12-09',
    '2026-12-10',
    '2026-12-11',
    '2026-12-12',
    '2026-12-13',
];
// Two days on each side of the week, so that bookings start before it and end after it.
const span = ['2026-12-05', '2026-12-06', ...days, '2026-12-14', '2026-12-15'];

/** Bookings with a start on one of the days and an end not before it, in whole minutes of a day. */
const bookings = fc
    .array(
        fc
            .tuple(
                fc.nat(span.length - 1),
                fc.nat(ROWS * 30 - 1),
                fc.nat(3),
                fc.nat(ROWS * 30 - 1),
            )
            .map(([startDay, startMinute, length, endMinute]) => {
                const endDay = Math.min(startDay + length, span.length - 1);

                return {
                    start: { day: span[startDay], minute: startMinute },
                    end: {
                        day: span[endDay],
                        minute:
                            endDay === startDay
                                ? Math.max(startMinute, endMinute)
                                : endMinute,
                    },
                };
            }),
        { maxLength: 40 },
    )
    .map((generated) =>
        generated.map((times, index): CalendarBooking => ({
            id: index + 1,
            title: `Booking ${index + 1}`,
            kind: 'event',
            status: null,
            cancelled: false,
            start: { ...times.start, at: 0, offset: null },
            end: { ...times.end, at: 0, offset: null },
            rooms: [],
            equipment: false,
            resources: [],
            colour: null,
            mine: false,
            roomApproval: null,
            equipmentApproval: null,
        })),
    );

describe('calendar layout properties @FR-CAL-036 @FR-CAL-041', () => {
    it('places every booking exactly once in each day it occupies, and overlapping blocks never in one column', () => {
        fc.assert(
            fc.property(bookings, (generated) => {
                const { blocks, bars } = layoutWeek(generated, days, true);
                expect(bars).toEqual([]);
                for (const booking of generated) {
                    const placed = blocks
                        .filter((block) => block.booking.id === booking.id)
                        .map((block) => block.day);
                    expect(placed).toEqual(occupied(booking, days));
                }
                for (const a of blocks) {
                    expect(a.top).toBeGreaterThanOrEqual(0);
                    expect(a.bottom).toBeLessThanOrEqual(ROWS);
                    expect(a.bottom).toBeGreaterThan(a.top);
                    expect(a.column).toBeLessThan(a.columns);
                    for (const b of blocks) {
                        const overlap =
                            a !== b &&
                            a.day === b.day &&
                            a.top < b.bottom &&
                            b.top < a.bottom;
                        if (overlap) {
                            expect(a.column).not.toBe(b.column);
                            expect(a.columns).toBe(b.columns);
                        }
                    }
                }
            }),
        );
    });

    it('without splitting, draws a booking over several days once as a bar, and bars that share a day never share a lane', () => {
        fc.assert(
            fc.property(bookings, (generated) => {
                const { blocks, bars, lanes } = layoutWeek(
                    generated,
                    days,
                    false,
                );
                for (const booking of generated) {
                    const shown = occupied(booking, days);
                    const asBars = bars.filter(
                        (bar) => bar.booking.id === booking.id,
                    );
                    const asBlocks = blocks.filter(
                        (block) => block.booking.id === booking.id,
                    );
                    if (shown.length === 0) {
                        expect([...asBars, ...asBlocks]).toEqual([]);
                    } else if (asBars.length === 1) {
                        expect([asBars[0].first, asBars[0].last]).toEqual([
                            shown[0],
                            shown[shown.length - 1],
                        ]);
                        expect(asBlocks).toEqual([]);
                    } else {
                        expect(asBars).toEqual([]);
                        expect(asBlocks.map((block) => block.day)).toEqual(
                            shown,
                        );
                        expect(asBlocks).toHaveLength(1);
                    }
                }
                for (const a of bars) {
                    expect(a.lane).toBeLessThan(lanes);
                    for (const b of bars) {
                        if (a !== b && a.first <= b.last && b.first <= a.last) {
                            expect(a.lane).not.toBe(b.lane);
                        }
                    }
                }
            }),
        );
    });
});
