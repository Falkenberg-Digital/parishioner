import { describe, expect, it } from 'vitest';
import {
    printScope,
    absenceDays,
    calendarAddress,
    freeRuns,
    heatOf,
    hiddenRows,
    lastDay,
    layoutBars,
    layoutDay,
    layoutWeek,
    nextDay,
    occupied,
    previousDay,
    rowLists,
    rowsOf,
    slotTimes,
    tallyYear,
    wallTime,
    withChanges,
    withRowAdded,
    withRowHidden,
    withRowList,
    withRowRemoved,
    yearMonths,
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
        resources: [],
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

    it('lays out every booking of a month row as one bar, clipped to the period @FR-CAL-025 @FR-CAL-034', () => {
        const month = Array.from(
            { length: 31 },
            (_, day) => `2026-12-${String(day + 1).padStart(2, '0')}`,
        );
        const { bars, lanes } = layoutBars(
            [
                booking(1, ['2026-11-28', '15:00'], ['2026-12-02', '11:00']),
                booking(2, ['2026-12-02', '10:00'], ['2026-12-02', '11:00']),
                booking(3, ['2026-12-31', '20:00'], ['2027-01-01', '02:00']),
                booking(4, ['2027-01-05', '10:00'], ['2027-01-05', '11:00']),
                booking(5, ['2026-12-03', '09:00'], ['2026-12-03', '10:00']),
            ],
            month,
        );
        expect(
            bars.map((bar) => [
                bar.booking.id,
                bar.first,
                bar.last,
                bar.lane,
                bar.before,
                bar.after,
            ]),
        ).toEqual([
            [1, 0, 1, 0, true, false],
            [2, 1, 1, 1, false, false],
            [5, 2, 2, 0, false, false],
            [3, 30, 30, 0, false, true],
        ]);
        expect(lanes).toBe(2);
    });

    it('writes the address of a view @FR-CAL-001', () => {
        expect(calendarAddress('month', { date: '2026-12-01' })).toBe(
            '/calendar/month?date=2026-12-01',
        );
        expect(calendarAddress('week', {})).toBe('/calendar/week');
        expect(calendarAddress('day', { group: 'equipment' })).toBe(
            '/calendar/day?group=equipment',
        );
        expect(
            withChanges(
                { by: 'resource', titles: '0' },
                { by: 'list', titles: '1' },
            ),
        ).toEqual({});
    });

    it('adds, changes, hides and removes the rows of the month view @FR-CAL-026 @FR-CAL-027 @FR-CAL-028', () => {
        const two = withRowAdded({ list: 'all' }, '4');
        expect(two).toEqual({ list: 'all', rows: '4' });
        const three = withRowAdded(two, 'all');
        expect(rowLists(three)).toEqual(['4', 'all']);
        expect(withRowList(three, 1, '9')).toEqual({
            list: '9',
            rows: '4,all',
        });
        expect(withRowList(three, 3, '7')).toEqual({
            list: 'all',
            rows: '4,7',
        });

        const hidden = withRowHidden(withRowHidden(three, 3, true), 2, true);
        expect(hidden.hidden).toBe('2,3');
        expect(hiddenRows(hidden)).toEqual([2, 3]);
        expect(withRowHidden(hidden, 2, false).hidden).toBe('3');
        // Removing a row moves the rows after it up, with their hidden state.
        expect(withRowRemoved(hidden, 2)).toEqual({
            hidden: '2',
            list: 'all',
            rows: 'all',
        });
        expect(withRowRemoved(withRowRemoved(three, 3), 2)).toEqual({
            list: 'all',
        });
        expect(hiddenRows({})).toEqual([]);
        expect(rowLists({})).toEqual([]);
    });

    it('lays out a day in one column per resource, with overlapping bookings side by side @FR-CAL-049 @FR-CAL-053', () => {
        const day = '2026-12-10';
        const concert = {
            ...booking(1, [day, '18:00'], [day, '20:00']),
            resources: ['room:1'],
        };
        const rehearsal = {
            ...booking(2, [day, '19:00'], [day, '21:00']),
            resources: ['room:1', 'room:2'],
        };
        const other = {
            ...booking(3, [day, '08:00'], [day, '09:00']),
            resources: ['equipment:1'],
        };
        const blocks = layoutDay(
            [concert, rehearsal, other],
            ['room:1', 'room:2'],
            day,
        );
        expect(
            blocks.map((block) => [
                block.booking.id,
                block.day,
                block.top,
                block.bottom,
                block.column,
                block.columns,
            ]),
        ).toEqual([
            [1, 0, 36, 40, 0, 2],
            [2, 0, 38, 42, 1, 2],
            [2, 1, 38, 42, 0, 1],
        ]);
    });

    it('finds the free runs of a day and the times of a slot @FR-CAL-054', () => {
        expect(rowsOf(390, 450)).toEqual({ top: 13, bottom: 15 });
        expect(rowsOf(400, 400)).toEqual({ top: 13, bottom: 14 });
        expect(
            freeRuns([
                rowsOf(0, 420),
                rowsOf(1080, 1200),
                { top: 40, bottom: 41 },
            ]),
        ).toEqual([
            { top: 14, bottom: 36 },
            { top: 41, bottom: 48 },
        ]);
        expect(freeRuns([{ top: 0, bottom: 48 }])).toEqual([]);
        expect(slotTimes('2026-12-31', { top: 41, bottom: 48 })).toEqual({
            start: '2026-12-31T20:30',
            end: '2027-01-01T00:00',
        });
        expect(nextDay('2028-02-28')).toBe('2028-02-29');
    });

    it('lays out a year as twelve months of thirty-one positions @FR-CAL-012', () => {
        const months = yearMonths(2028);
        expect(months).toHaveLength(12);
        expect(months.every((month) => month.positions.length === 31)).toBe(
            true,
        );
        const dates = months.flatMap((month) =>
            month.positions.filter((day) => day !== null),
        );
        expect(dates).toHaveLength(366);
        expect(new Set(dates).size).toBe(366);
        expect(months[1].positions.slice(27)).toEqual([
            '2028-02-28',
            '2028-02-29',
            null,
            null,
        ]);
        expect(months[3].positions[30]).toBeNull();
        expect(months[11]).toEqual(expect.objectContaining({ month: 12 }));
        expect(months[11].positions[30]).toBe('2028-12-31');
        expect(yearMonths(2027)[1].positions[28]).toBeNull();
    });

    it('counts the bookings that occupy and that start on each day of the year @FR-CAL-015 @FR-CAL-014', () => {
        const before = booking(
            1,
            ['2025-12-31', '20:00'],
            ['2026-01-01', '02:00'],
        );
        const camp = booking(
            2,
            ['2026-07-03', '15:00'],
            ['2026-07-06', '00:00'],
        );
        const morning = {
            ...booking(3, ['2026-07-03', '08:00'], ['2026-07-03', '09:00']),
            start: { day: '2026-07-03', minute: 480, at: 10, offset: null },
        };
        const year = [
            '2026-01-01',
            '2026-07-03',
            '2026-07-04',
            '2026-07-05',
            '2026-07-06',
        ];
        const tally = tallyYear([camp, before, morning], year);

        // A booking over several days counts on each day it occupies, but starts on one.
        expect(tally['2026-01-01']).toEqual({
            occupy: 1,
            start: 0,
            bookings: [before],
        });
        expect(tally['2026-07-03']).toEqual({
            occupy: 2,
            start: 2,
            bookings: [camp, morning],
        });
        expect(tally['2026-07-05']).toEqual({
            occupy: 1,
            start: 0,
            bookings: [camp],
        });
        // It ends at midnight, so it does not occupy the day it ends on; a day without bookings has no tally.
        expect(tally['2026-07-06']).toBeUndefined();
        expect(Object.keys(tally)).toHaveLength(4);
    });

    it('shades a day as empty, normal or highlighted against an inclusive threshold @FR-CAL-014', () => {
        expect(heatOf(undefined, 3)).toBe('empty');
        expect(heatOf({ occupy: 2, start: 0, bookings: [] }, 1)).toBe('normal');
        expect(heatOf({ occupy: 3, start: 2, bookings: [] }, 3)).toBe('normal');
        expect(heatOf({ occupy: 3, start: 3, bookings: [] }, 3)).toBe('high');
        expect(heatOf({ occupy: 5, start: 4, bookings: [] }, 3)).toBe('high');
    });

    it('leaves the defaults of the year view out of its address @FR-CAL-013', () => {
        expect(
            withChanges(
                { mode: 'heat', threshold: '5', labels: '1' },
                { mode: 'calendar', threshold: '3', labels: '0' },
            ),
        ).toEqual({});
        expect(calendarAddress('year', { mode: 'heat' })).toBe(
            '/calendar/year?mode=heat',
        );
    });

    it('marks each day of an absence of a shown group once per type @FR-CAL-018', () => {
        const year = ['2026-12-29', '2026-12-30', '2026-12-31'];
        expect(
            absenceDays(
                [
                    {
                        entries: [
                            {
                                type: 'Holiday',
                                first: '2026-12-20',
                                last: '2026-12-30',
                            },
                        ],
                    },
                    {
                        entries: [
                            {
                                type: 'Holiday',
                                first: '2026-12-30',
                                last: '2027-01-03',
                            },
                            {
                                type: 'Course',
                                first: '2026-12-30',
                                last: '2026-12-30',
                            },
                        ],
                    },
                ],
                year,
            ),
        ).toEqual({
            '2026-12-29': ['Holiday'],
            '2026-12-30': ['Holiday', 'Course'],
            '2026-12-31': ['Holiday'],
        });
        expect(absenceDays([], year)).toEqual({});
    });
});

describe('printScope', () => {
    const translate = (
        key: string,
        replacements: Record<string, string | number> = {},
    ) => `${key}(${Object.values(replacements).join('|')})`;
    const parishes = [{ value: 4, label: 'St. Martin' }];

    it('@FR-CAL-022 names the list and the parish, or all parishes', () => {
        expect(printScope(translate, 'Gottesdienste', parishes, 4)).toBe(
            'calendar.print.scope(Gottesdienste|St. Martin)',
        );
        expect(printScope(translate, 'Gottesdienste', parishes, null)).toBe(
            'calendar.print.scope(Gottesdienste|calendar.parish.all())',
        );
        expect(printScope(translate, null, parishes, 9)).toBe(
            'calendar.print.scope(calendar.list.unknown()|calendar.parish.all())',
        );
    });
});
