import { describe, expect, it } from 'vitest';
import { mainNavigation } from './navigation';

describe('mainNavigation @NFR-SEC-015', () => {
    it('offers the administration only to an account that administers the tenant', () => {
        expect(mainNavigation([]).map((item) => item.title)).toEqual([
            'nav.dashboard',
        ]);
        expect(
            mainNavigation(['bookings.create']).map((item) => item.title),
        ).toEqual(['nav.dashboard']);
        expect(
            mainNavigation(['tenant.administer']).map((item) => item.title),
        ).toEqual([
            'nav.dashboard',
            'nav.accounts',
            'nav.parishes',
            'nav.catalogs',
            'nav.audit',
            'nav.tenant_settings',
        ]);
        expect(mainNavigation(['tenant.administer'])[1].href).toMatchObject({
            url: '/admin/accounts',
        });
        expect(mainNavigation(['tenant.administer'])[2].href).toMatchObject({
            url: '/admin/parishes',
        });
        expect(mainNavigation(['tenant.administer'])[3].href).toMatchObject({
            url: '/admin/catalogs',
        });
        expect(mainNavigation(['tenant.administer'])[4].href).toMatchObject({
            url: '/admin/audit',
        });
        expect(mainNavigation(['tenant.administer'])[5].href).toMatchObject({
            url: '/admin/settings',
        });
    });

    it('offers the resource catalog to an account that maintains rooms and equipment', () => {
        expect(
            mainNavigation(['resources.maintain']).map((item) => item.title),
        ).toEqual(['nav.dashboard', 'nav.resources']);
        expect(mainNavigation(['resources.maintain'])[1].href).toMatchObject({
            url: '/resources',
        });
    });
});
