import { describe, expect, it } from 'vitest';
import { allGranted, permissionGroups, summarise } from './permissions';

describe('permission groups @FR-ADM-001', () => {
    const everything = permissionGroups.flatMap((group) => group.permissions);

    it('knows all twelve permissions once', () => {
        expect(everything).toHaveLength(12);
        expect(new Set(everything).size).toBe(12);
    });

    it('is complete only when every permission is granted', () => {
        expect(allGranted(everything)).toBe(true);
        expect(allGranted(everything.slice(1))).toBe(false);
        expect(allGranted([])).toBe(false);
    });

    it('lists only the groups that hold a granted permission, with what is granted', () => {
        const groups = summarise(['bookings.create', 'rooms.approve']);

        expect(
            groups.map((group) => [
                group.key,
                group.granted.length,
                group.permissions.length,
            ]),
        ).toEqual([
            ['bookings', 1, 4],
            ['approvals', 1, 3],
        ]);
        expect(summarise([])).toEqual([]);
    });

    it('shows a permission it does not know in a group of its own', () => {
        expect(summarise(['audit.view']).map((group) => group.key)).toEqual([
            'other',
        ]);
    });
});
