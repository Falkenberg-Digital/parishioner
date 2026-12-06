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
            url: '/admin/audit',
        });
        expect(mainNavigation(['tenant.administer'])[4].href).toMatchObject({
            url: '/admin/settings',
        });
    });
});
