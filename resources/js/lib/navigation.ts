import { index as accounts } from '@/routes/admin/accounts';
import { index as audit } from '@/routes/admin/audit';
import { index as catalogs } from '@/routes/admin/catalogs';
import { index as holidays } from '@/routes/admin/holidays';
import { index as parishes } from '@/routes/admin/parishes';
import { index as publicationAreas } from '@/routes/admin/publication-areas';
import { edit as tenantSettings } from '@/routes/admin/settings';
import { index as approvals } from '@/routes/approvals';
import { index as bookings } from '@/routes/bookings';
import { index as resources } from '@/routes/resources';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

/**
 * The main navigation for an account holding `permissions`, without icons: an entry appears only
 * when the account may use what it leads to (NFR-SEC-015); the server checks every request again.
 */
export function mainNavigation(permissions: readonly string[]): NavItem[] {
    const items: NavItem[] = [
        { title: 'nav.dashboard', href: dashboard() },
        { title: 'nav.bookings', href: bookings() },
    ];

    if (
        permissions.includes('rooms.approve') ||
        permissions.includes('equipment.approve')
    ) {
        items.push({ title: 'nav.approvals', href: approvals() });
    }

    if (permissions.includes('resources.maintain')) {
        items.push({ title: 'nav.resources', href: resources() });
    }

    if (permissions.includes('tenant.administer')) {
        items.push(
            { title: 'nav.accounts', href: accounts() },
            { title: 'nav.parishes', href: parishes() },
            { title: 'nav.catalogs', href: catalogs() },
            { title: 'nav.publication_areas', href: publicationAreas() },
            { title: 'nav.holidays', href: holidays() },
            { title: 'nav.audit', href: audit() },
            { title: 'nav.tenant_settings', href: tenantSettings() },
        );
    }

    return items;
}
