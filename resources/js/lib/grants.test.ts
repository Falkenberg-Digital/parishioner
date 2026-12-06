import { describe, expect, it } from 'vitest';
import {
    chooseRegion,
    editable,
    offered,
    payload,
    toggleParish,
    type EditableGrant,
    type ParishChoice,
} from './grants';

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

describe('regions in the grant form @FR-ADM-003', () => {
    const parishes: ParishChoice[] = [
        { id: 1, name: 'Baden', active: true, region: 10 },
        { id: 2, name: 'Wettingen', active: true, region: 10 },
        { id: 3, name: 'Ennetbaden', active: false, region: 10 },
        { id: 4, name: 'Brugg', active: true, region: null },
        { id: 5, name: 'Windisch', active: true, region: 20 },
    ];

    it('offers the active parishes and a deactivated one only while the grant names it', () => {
        const grant: EditableGrant = {
            key: 'k',
            scope: 'parishes',
            parishes: [],
        };
        expect(offered(parishes, grant).map((parish) => parish.id)).toEqual([
            1, 2, 4, 5,
        ]);

        grant.parishes = [3];
        expect(offered(parishes, grant).map((parish) => parish.id)).toEqual([
            1, 2, 3, 4, 5,
        ]);
    });

    it('chooses the active parishes of a region and keeps the others', () => {
        const grant: EditableGrant = {
            key: 'k',
            scope: 'parishes',
            parishes: [4],
        };

        chooseRegion(grant, parishes, 10);

        expect(grant.parishes).toEqual([1, 2, 4]);
    });
});
