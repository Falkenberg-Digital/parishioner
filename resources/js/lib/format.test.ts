import { describe, expect, it } from 'vitest';
import {
    formatBytes,
    formatDate,
    formatDateTime,
    formatTime,
    monthName,
    monthOnly,
    formatDayRange,
    weekDayName,
    weekDays,
    weekDayShort,
    type Formatting,
} from './format';

const zurich: Formatting = {
    locale: 'de-CH',
    timeZone: 'Europe/Zurich',
    dateOrder: 'locale',
    weekStart: 1,
};

// 2026-12-07T08:00:00Z
const monday = 1_796_630_400;

describe('formatDateTime @NFR-I18N-004 @NFR-I18N-007', () => {
    it('writes an instant in the tenant zone, whatever the browser zone', () => {
        expect(formatDateTime(monday, zurich)).toBe('07.12.2026, 09:00');
        expect(
            formatDateTime(monday, {
                ...zurich,
                locale: 'en-CH',
                timeZone: 'UTC',
            }),
        ).toBe('7 Dec 2026, 08:00');
        expect(
            formatDateTime(monday, {
                ...zurich,
                locale: 'en-US',
                timeZone: 'America/New_York',
            }),
        ).toBe('Dec 7, 2026, 3:00 AM');
    });

    it('follows the tenant date order over the locale @NFR-I18N-006', () => {
        expect(formatDateTime(monday, { ...zurich, dateOrder: 'ymd' })).toBe(
            '2026.12.07 09:00',
        );
        expect(formatDate(monday, { ...zurich, dateOrder: 'mdy' })).toBe(
            '12.07.2026',
        );
        expect(
            formatDate(monday, {
                ...zurich,
                locale: 'en-US',
                dateOrder: 'dmy',
            }),
        ).toBe('07/12/2026');
        expect(formatDate(monday, zurich)).toBe('07.12.2026');
    });

    it('writes the local times around both clock changes @NFR-I18N-009', () => {
        // 2026-03-29: 01:59:59 UTC is 03:59:59 summer time; 00:59 UTC is 01:59 winter time.
        expect(formatTime(Date.UTC(2026, 2, 29, 0, 59) / 1000, zurich)).toBe(
            '01:59',
        );
        expect(formatTime(Date.UTC(2026, 2, 29, 1, 0) / 1000, zurich)).toBe(
            '03:00',
        );
        // 2026-10-25: 02:30 local happens twice, at 00:30 and 01:30 UTC.
        expect(formatTime(Date.UTC(2026, 9, 25, 0, 30) / 1000, zurich)).toBe(
            '02:30',
        );
        expect(formatTime(Date.UTC(2026, 9, 25, 1, 30) / 1000, zurich)).toBe(
            '02:30',
        );
        expect(formatTime(Date.UTC(2026, 9, 25, 2, 0) / 1000, zurich)).toBe(
            '03:00',
        );
    });
});

describe('weekDays @NFR-I18N-006', () => {
    it('starts the week on the tenant first day', () => {
        expect(weekDays(zurich)).toEqual([1, 2, 3, 4, 5, 6, 7]);
        expect(weekDays({ ...zurich, weekStart: 7 })).toEqual([
            7, 1, 2, 3, 4, 5, 6,
        ]);
        expect(weekDays({ ...zurich, weekStart: 3 })).toEqual([
            3, 4, 5, 6, 7, 1, 2,
        ]);
    });
});

describe('weekDayName @NFR-I18N-006', () => {
    it('names each day in the formatting locale', () => {
        expect(weekDayName(1, zurich)).toBe('Montag');
        expect(weekDayName(7, zurich)).toBe('Sonntag');
        expect(weekDayName(3, { ...zurich, locale: 'en-CH' })).toBe(
            'Wednesday',
        );
    });
});

describe('weekDayShort and monthName @FR-CAL-024 @NFR-I18N-006', () => {
    it('names a day briefly and a month with its year in the formatting locale', () => {
        expect(weekDayShort(6, zurich)).toBe('Sa');
        expect(weekDayShort(1, { ...zurich, locale: 'en-CH' })).toBe('Mon');
        expect(monthName(2026, 12, zurich)).toBe('Dezember 2026');
        expect(monthName(2027, 1, { ...zurich, locale: 'en-CH' })).toBe(
            'January 2027',
        );
    });

    it('names a month without its year @FR-CAL-012', () => {
        expect(monthOnly(3, zurich)).toBe('März');
        expect(monthOnly(12, { ...zurich, locale: 'en-CH' })).toBe('December');
    });
});

describe('formatBytes @FR-EVT-022', () => {
    const english: Formatting = { ...zurich, locale: 'en-GB' };

    it.each([
        [0, '0 byte'],
        [1023, '1,023 byte'],
        [1024, '1 kB'],
        [1536, '1.5 kB'],
        [1024 * 1024 - 1, '1,024 kB'],
        [10 * 1024 * 1024, '10 MB'],
        [2.25 * 1024 * 1024, '2.3 MB'],
    ])('writes %i bytes as %s', (bytes, text) => {
        expect(formatBytes(bytes, english)).toBe(text);
    });

    it('follows the locale', () => {
        expect(formatBytes(1536, { ...zurich, locale: 'de-DE' })).toBe(
            '1,5 kB',
        );
    });
});

describe('formatDayRange @NFR-I18N-004', () => {
    it('writes a period of local days once, sharing the month and year where it can', () => {
        expect(formatDayRange('2026-12-07', '2026-12-13', zurich)).toBe(
            '07.–13.12.2026',
        );
        // The locale's own pattern spaces the dash between different months.
        expect(
            formatDayRange('2026-11-30', '2026-12-06', zurich).replace(
                /\s/gu,
                ' ',
            ),
        ).toBe('30.11. – 06.12.2026');
        expect(
            formatDayRange('2026-12-28', '2027-01-03', zurich).replace(
                /\s/gu,
                ' ',
            ),
        ).toBe('28.12.2026 – 03.01.2027');
        const dmy: Formatting = { ...zurich, dateOrder: 'dmy' };
        expect(formatDayRange('2026-12-07', '2026-12-13', dmy)).toBe(
            '07.–13.12.2026',
        );
        expect(formatDayRange('2026-11-30', '2026-12-06', dmy)).toBe(
            '30.11.–06.12.2026',
        );
        expect(formatDayRange('2026-12-28', '2027-01-03', dmy)).toBe(
            '28.12.2026–03.01.2027',
        );
        expect(
            formatDayRange('2026-12-07', '2026-12-13', {
                ...dmy,
                dateOrder: 'ymd',
            }),
        ).toBe('2026.12.07 – 2026.12.13');
        expect(formatDayRange('2026-12-07', '2026-12-07', dmy)).toBe(
            '07.12.2026',
        );
    });
});
