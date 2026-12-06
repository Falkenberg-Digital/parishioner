import { describe, expect, it } from 'vitest';
import { formatDay, sortDates } from '@/lib/series';

const swiss = {
    locale: 'de-CH',
    timeZone: 'Pacific/Kiritimati',
    dateOrder: 'dmy',
    weekStart: 1,
} as const;

describe('series dates', () => {
    it('@FR-SER-009 sorts the list of a series by date', () => {
        expect(sortDates(['2027-04-11', '2027-03-21', '2027-03-29'])).toEqual([
            '2027-03-21',
            '2027-03-29',
            '2027-04-11',
        ]);
    });

    it('@FR-SER-008 writes a date of the list on its own day in every zone', () => {
        expect(formatDay('2027-03-28', swiss)).toBe('28.03.2027');
        expect(
            formatDay('2027-03-28', {
                ...swiss,
                timeZone: 'Pacific/Pago_Pago',
                dateOrder: 'ymd',
            }),
        ).toBe('2027.03.28');
    });
});
