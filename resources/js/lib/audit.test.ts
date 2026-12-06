import { describe, expect, it } from 'vitest';
import { auditChanges, dayOf, daySpan } from './audit';

describe('auditChanges @FR-ADM-029', () => {
    it('shows the previous and the new value of each key', () => {
        expect(
            auditChanges(
                { value: '30', grants: { 'news.manage': [] } },
                { value: '60', extra: 1 },
            ),
        ).toEqual([
            { key: 'extra', before: null, after: '1' },
            { key: 'grants', before: '{"news.manage":[]}', after: null },
            { key: 'value', before: '30', after: '60' },
        ]);
    });

    it('has nothing to show for a record without values', () => {
        expect(auditChanges(null, null)).toEqual([]);
        expect(auditChanges({ value: null }, null)).toEqual([
            { key: 'value', before: null, after: null },
        ]);
        expect(auditChanges(null, { sessions: 2 })).toEqual([
            { key: 'sessions', before: null, after: '2' },
        ]);
    });
});

describe('daySpan and dayOf @FR-ADM-034', () => {
    const zurich = 'Europe/Zurich';

    it('spans whole days in the browser time zone', () => {
        expect(daySpan('2026-12-01', '2026-12-31', zurich)).toEqual({
            from: Date.UTC(2026, 10, 30, 23) / 1000,
            until: Date.UTC(2026, 11, 31, 23) / 1000,
        });
        expect(daySpan('', '', zurich)).toEqual({ from: null, until: null });
    });

    it('spans a day of the clock change by its true length', () => {
        const spring = daySpan('2026-03-29', '2026-03-29', zurich);
        const autumn = daySpan('2026-10-25', '2026-10-25', zurich);

        expect((spring.until! - spring.from!) / 3600).toBe(23);
        expect(spring.from).toBe(Date.UTC(2026, 2, 28, 23) / 1000);
        expect((autumn.until! - autumn.from!) / 3600).toBe(25);
        expect(autumn.from).toBe(Date.UTC(2026, 9, 24, 22) / 1000);
        expect(daySpan('2026-06-01', '', 'Pacific/Auckland').from).toBe(
            Date.UTC(2026, 4, 31, 12) / 1000,
        );
    });

    it('uses the browser time zone when none is given', () => {
        const span = daySpan('2026-12-01', '2026-12-01');
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        expect(span).toEqual(daySpan('2026-12-01', '2026-12-01', zone));
        expect(dayOf(span.from)).toBe('2026-12-01');
        expect(dayOf(span.until, -1)).toBe('2026-12-01');
    });

    it('shows the day of an instant again', () => {
        const span = daySpan('2026-12-01', '2026-12-31', zurich);

        expect(dayOf(span.from, 0, zurich)).toBe('2026-12-01');
        expect(dayOf(span.until, -1, zurich)).toBe('2026-12-31');
        expect(dayOf(span.from, 0, 'UTC')).toBe('2026-11-30');
        expect(dayOf(null)).toBe('');
    });
});
