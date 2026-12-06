import { describe, expect, it } from 'vitest';
import { editable, payload, toggleParish } from './grants';

describe('grants @FR-USR-011 @NFR-SEC-013', () => {
    it('reads each permission as not granted, granted for the whole tenant or for parishes', () => {
        expect(
            editable([
                { key: 'news.manage', granted: false, parishes: [] },
                { key: 'bookings.create', granted: true, parishes: [] },
                { key: 'bookings.edit-all', granted: true, parishes: [2, 5] },
            ]),
        ).toEqual([
            { key: 'news.manage', scope: 'none', parishes: [] },
            { key: 'bookings.create', scope: 'all', parishes: [] },
            { key: 'bookings.edit-all', scope: 'parishes', parishes: [2, 5] },
        ]);
    });

    it('sends only what is granted, and a parish scope without parishes grants nothing', () => {
        expect(
            payload([
                { key: 'news.manage', scope: 'none', parishes: [3] },
                { key: 'bookings.create', scope: 'all', parishes: [3] },
                { key: 'bookings.edit-all', scope: 'parishes', parishes: [2] },
                { key: 'resources.approve', scope: 'parishes', parishes: [] },
            ]),
        ).toEqual([
            { permission: 'bookings.create', parishes: [] },
            { permission: 'bookings.edit-all', parishes: [2] },
        ]);
    });

    it('adds a parish once, in order, and removes it', () => {
        const grant = {
            key: 'bookings.create',
            scope: 'parishes' as const,
            parishes: [5],
        };

        toggleParish(grant, 2, true);
        toggleParish(grant, 2, true);
        expect(grant.parishes).toEqual([2, 5]);
        toggleParish(grant, 5, false);
        expect(grant.parishes).toEqual([2]);
    });
});
