import { describe, expect, it } from 'vitest';
import { mainNavigation } from './navigation';

describe('mainNavigation @NFR-SEC-015', () => {
    it('offers the administration only to an account that administers the tenant', () => {
        expect(mainNavigation([]).map((item) => item.title)).toEqual([
            'nav.dashboard',
            'nav.bookings',
        ]);
        expect(
            mainNavigation(['bookings.create']).map((item) => item.title),
        ).toEqual(['nav.dashboard', 'nav.bookings']);
        expect(
            mainNavigation(['tenant.administer']).map((item) => item.title),
        ).toEqual([
            'nav.dashboard',
            'nav.bookings',
            'nav.accounts',
            'nav.parishes',
            'nav.catalogs',
            'nav.publication_areas',
            'nav.holidays',
            'nav.audit',
            'nav.tenant_settings',
        ]);
        expect(mainNavigation(['tenant.administer'])[2].href).toMatchObject({
            url: '/admin/accounts',
        });
        expect(mainNavigation(['tenant.administer'])[3].href).toMatchObject({
            url: '/admin/parishes',
        });
        expect(mainNavigation(['tenant.administer'])[4].href).toMatchObject({
            url: '/admin/catalogs',
        });
        expect(mainNavigation(['tenant.administer'])[5].href).toMatchObject({
            url: '/admin/publication-areas',
        });
        expect(mainNavigation(['tenant.administer'])[6].href).toMatchObject({
            url: '/admin/holidays',
        });
        expect(mainNavigation(['tenant.administer'])[7].href).toMatchObject({
            url: '/admin/audit',
        });
        expect(mainNavigation(['tenant.administer'])[8].href).toMatchObject({
            url: '/admin/settings',
        });
    });

    it('offers the bookings to every account', () => {
        expect(mainNavigation([])[1].href).toMatchObject({ url: '/bookings' });
    });

    it('offers the resource catalog to an account that maintains rooms and equipment', () => {
        expect(
            mainNavigation(['resources.maintain']).map((item) => item.title),
        ).toEqual(['nav.dashboard', 'nav.bookings', 'nav.resources']);
        expect(mainNavigation(['resources.maintain'])[2].href).toMatchObject({
            url: '/resources',
        });
    });

    it('offers the approval queue to an account that approves rooms or equipment @FR-BKG-021', () => {
        for (const permission of ['rooms.approve', 'equipment.approve']) {
            expect(
                mainNavigation([permission]).map((item) => item.title),
            ).toEqual(['nav.dashboard', 'nav.bookings', 'nav.approvals']);
        }
        expect(mainNavigation(['rooms.approve'])[2].href).toMatchObject({
            url: '/approvals',
        });
    });
});
