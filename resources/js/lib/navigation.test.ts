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
        ).toEqual(['nav.dashboard', 'nav.accounts']);
        expect(mainNavigation(['tenant.administer'])[1].href).toMatchObject({
            url: '/admin/accounts',
        });
    });
});
