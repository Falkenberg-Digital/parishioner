import { index as accounts } from '@/routes/admin/accounts';
import { index as audit } from '@/routes/admin/audit';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

/**
 * The main navigation for an account holding `permissions`, without icons: an entry appears only
 * when the account may use what it leads to (NFR-SEC-015); the server checks every request again.
 */
export function mainNavigation(permissions: readonly string[]): NavItem[] {
    const items: NavItem[] = [{ title: 'nav.dashboard', href: dashboard() }];

    if (permissions.includes('tenant.administer')) {
        items.push(
            { title: 'nav.accounts', href: accounts() },
            { title: 'nav.audit', href: audit() },
        );
    }

    return items;
}
