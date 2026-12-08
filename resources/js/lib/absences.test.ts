import { describe, expect, it } from 'vitest';
import type { Absence } from './absences';
import {
    absencesAddress,
    addDays,
    isoWeek,
    monthGrid,
    onDay,
    stepMonth,
    yearRow,
} from './absences';

const absence = (
    id: number,
    person: number,
    name: string,
    typeName: string,
    ranges: [string, string][],
    group = 1,
): Absence => ({
    id,
    person,
    name,
    group,
    type: id,
    typeName,
    ranges,
    keeps: true,
});

describe('the month calendar of the absence view @FR-ABS-009 @FR-ABS-010', () => {
    it('lays out the weeks of a month from the first day of the week, each with its week number', () => {
        const weeks = monthGrid('2027-02', 1);
        expect(weeks).toHaveLength(4);
        expect(weeks[0].days[0]).toEqual({ date: '2027-02-01', inMonth: true });
        expect(weeks.map((week) => week.week)).toEqual([5, 6, 7, 8]);
        const sunday = monthGrid('2027-01', 7);
        expect(sunday[0].days[0]).toEqual({
            date: '2026-12-27',
            inMonth: false,
        });
        expect(sunday.at(-1)?.days.at(-1)).toEqual({
            date: '2027-02-06',
            inMonth: false,
        });
    });

    it('numbers the weeks as ISO 8601 does, across the turn of a year', () => {
        expect(isoWeek('2026-12-31')).toBe(53);
        expect(isoWeek('2027-01-03')).toBe(53);
        expect(isoWeek('2027-01-04')).toBe(1);
        expect(isoWeek('2024-12-30')).toBe(1);
    });

    it('steps by month and by year, and counts days by the calendar', () => {
        expect(stepMonth('2027-01', -1)).toBe('2026-12');
        expect(stepMonth('2026-12', 1)).toBe('2027-01');
        expect(stepMonth('2027-03', 12)).toBe('2028-03');
        expect(addDays('2026-03-28', 2)).toBe('2026-03-30');
        expect(addDays('2026-10-24', 2)).toBe('2026-10-26');
    });
});

describe('the absences of a day @FR-ABS-018 @FR-ABS-022 @FR-ABS-029', () => {
    const anna = absence(1, 7, 'Anna Muster', 'Ferien', [
        ['2027-01-04', '2027-01-08'],
    ]);
    const course = absence(2, 7, 'Anna Muster', 'Weiterbildung', [
        ['2027-01-06', '2027-01-06'],
    ]);
    const elsewhere = absence(
        3,
        7,
        'Anna Muster',
        'Ferien',
        [['2027-01-04', '2027-01-08']],
        2,
    );
    const bruno = absence(4, 8, 'Bruno Beispiel', 'Krankheit', [
        ['2027-01-05', '2027-01-05'],
        ['2027-01-07', '2027-01-07'],
    ]);

    it('shows a person once per day with every type as text by default, and every record when asked', () => {
        expect(
            onDay([anna, course, elsewhere, bruno], '2027-01-06', false).map(
                (entry) => [entry.name, entry.types],
            ),
        ).toEqual([['Anna Muster', ['Ferien', 'Weiterbildung']]]);
        expect(
            onDay([anna, course, elsewhere, bruno], '2027-01-06', true),
        ).toHaveLength(3);
        expect(
            onDay([anna, bruno], '2027-01-05', false).map(
                (entry) => entry.name,
            ),
        ).toEqual(['Anna Muster', 'Bruno Beispiel']);
        expect(onDay([bruno], '2027-01-06', false)).toEqual([]);
    });
});

describe('the yearly list @FR-ABS-011 @FR-ABS-012', () => {
    it("groups a member's ranges by type within the year, clipped to it", () => {
        const turn = absence(1, 7, 'Anna Muster', 'Ferien', [
            ['2026-12-28', '2027-01-03'],
            ['2027-07-01', '2027-07-01'],
        ]);
        const ill = absence(2, 7, 'Anna Muster', 'Krankheit', [
            ['2027-03-01', '2027-03-02'],
        ]);
        const other = absence(3, 8, 'Bruno Beispiel', 'Ferien', [
            ['2027-03-01', '2027-03-02'],
        ]);
        expect(
            yearRow([turn, ill, other], 1, 7, '2027').map((row) => [
                row.type,
                row.ranges,
            ]),
        ).toEqual([
            [
                'Ferien',
                [
                    ['2027-01-01', '2027-01-03'],
                    ['2027-07-01', '2027-07-01'],
                ],
            ],
            ['Krankheit', [['2027-03-01', '2027-03-02']]],
        ]);
        expect(yearRow([turn], 2, 7, '2027')).toEqual([]);
        expect(yearRow([turn], 1, 7, '2028')).toEqual([]);
    });

    it('keeps the view, its period, its groups and its switches in the address @FR-ABS-017', () => {
        const state = {
            view: 'month' as const,
            month: '2027-01',
            year: '2027',
            groups: '1,2',
            all: false,
            archived: false,
        };
        expect(absencesAddress(state)).toBe(
            '/absences?month=2027-01&groups=1%2C2',
        );
        expect(
            absencesAddress({
                ...state,
                view: 'year',
                all: true,
                archived: true,
                groups: '',
            }),
        ).toBe('/absences?view=year&year=2027&all=1&archived=1');
    });
});
