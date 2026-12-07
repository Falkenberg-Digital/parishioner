import { describe, expect, it } from 'vitest';
import {
    lastDay,
    layoutWeek,
    occupied,
    previousDay,
    wallTime,
    withChanges,
} from './calendar';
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

function booking(
    id: number,
    start: [string, string],
    end: [string, string],
): CalendarBooking {
    const minute = (time: string) =>
        Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

    return {
        id,
        title: `Booking ${id}`,
        kind: 'event',
        status: 'planned',
        cancelled: false,
        start: { day: start[0], minute: minute(start[1]), at: 0, offset: null },
        end: { day: end[0], minute: minute(end[1]), at: 0, offset: null },
        rooms: [],
        equipment: false,
        colour: null,
        mine: false,
        roomApproval: null,
        equipmentApproval: null,
    };
}

describe('calendar geometry', () => {
    it('ends a booking that ends at midnight on the day before @FR-CAL-025', () => {
        const night = booking(
            1,
            ['2026-12-08', '22:00'],
            ['2026-12-09', '00:00'],
        );
        expect(lastDay(night)).toBe('2026-12-08');
        expect(occupied(night, days)).toEqual([1]);
        // A booking that takes no time at midnight still occupies its day.
        expect(
            occupied(
                booking(2, ['2026-12-09', '00:00'], ['2026-12-09', '00:00']),
                days,
            ),
        ).toEqual([2]);
        expect(previousDay('2027-01-01')).toBe('2026-12-31');
        expect(previousDay('2028-03-01')).toBe('2028-02-29');
    });

    it('places a booking at the rows of its start and end, in half hours @FR-CAL-036', () => {
        const { blocks } = layoutWeek(
            [booking(1, ['2026-12-09', '09:15'], ['2026-12-09', '10:40'])],
            days,
            true,
        );
        expect(blocks).toHaveLength(1);
        expect(blocks[0]).toMatchObject({
            day: 2,
            top: 18,
            bottom: 22,
            column: 0,
            columns: 1,
            before: false,
            after: false,
        });
    });

    it('puts overlapping bookings side by side and lets a later one take a free column @FR-CAL-036', () => {
        const { blocks } = layoutWeek(
            [
                booking(1, ['2026-12-07', '09:00'], ['2026-12-07', '11:00']),
                booking(2, ['2026-12-07', '10:00'], ['2026-12-07', '12:00']),
                booking(3, ['2026-12-07', '11:00'], ['2026-12-07', '11:30']),
                booking(4, ['2026-12-07', '14:00'], ['2026-12-07', '15:00']),
            ],
            days,
            true,
        );
        const of = (id: number) =>
            blocks.find((block) => block.booking.id === id);
        expect(of(1)).toMatchObject({ column: 0, columns: 2 });
        expect(of(2)).toMatchObject({ column: 1, columns: 2 });
        // The first column is free again at eleven.
        expect(of(3)).toMatchObject({ column: 0, columns: 2 });
        expect(of(4)).toMatchObject({ column: 0, columns: 1 });
    });

    it('splits a booking over several days into one block a day, or draws it as one bar @FR-CAL-041', () => {
        const camp = booking(
            1,
            ['2026-12-06', '15:00'],
            ['2026-12-09', '11:00'],
        );
        const split = layoutWeek([camp], days, true);
        expect(
            split.blocks.map((block) => [
                block.day,
                block.top,
                block.bottom,
                block.before,
                block.after,
            ]),
        ).toEqual([
            [0, 0, 48, true, true],
            [1, 0, 48, true, true],
            [2, 0, 22, true, false],
        ]);
        const whole = layoutWeek(
            [
                camp,
                booking(2, ['2026-12-09', '08:00'], ['2026-12-10', '09:00']),
            ],
            days,
            false,
        );
        expect(whole.blocks).toEqual([]);
        expect(
            whole.bars.map((bar) => [
                bar.booking.id,
                bar.first,
                bar.last,
                bar.lane,
                bar.before,
                bar.after,
            ]),
        ).toEqual([
            [1, 0, 2, 0, true, false],
            [2, 2, 3, 1, false, false],
        ]);
        expect(whole.lanes).toBe(2);
    });

    it('leaves out a booking outside the week', () => {
        expect(
            layoutWeek(
                [booking(1, ['2026-12-14', '10:00'], ['2026-12-14', '11:00'])],
                days,
                true,
            ).blocks,
        ).toEqual([]);
    });

    it('changes an address and leaves defaults out @FR-CAL-003', () => {
        expect(
            withChanges(
                { date: '2026-12-09', list: '4' },
                { list: '7', own: '1', split: '1', cancelled: '0' },
            ),
        ).toEqual({
            date: '2026-12-09',
            list: '7',
            own: '1',
        });
        expect(
            withChanges(
                { date: '2026-12-09', own: '1', parish: '2' },
                { own: '0', parish: null },
            ),
        ).toEqual({ date: '2026-12-09' });
        expect(
            withChanges({}, { days: 'public_holiday,school_holiday' }),
        ).toEqual({});
        expect(withChanges({}, { days: 'none' })).toEqual({ days: 'none' });
        // One state has one address: the parameters are sorted by name.
        expect(
            Object.keys(
                withChanges(
                    { date: '2026-12-20' },
                    { own: '1', colour: 'rooms' },
                ),
            ),
        ).toEqual(['colour', 'date', 'own']);
    });

    it('writes a wall-clock minute as hours and minutes', () => {
        expect(wallTime(0)).toBe('00:00');
        expect(wallTime(570)).toBe('09:30');
        expect(wallTime(1439)).toBe('23:59');
    });
});
