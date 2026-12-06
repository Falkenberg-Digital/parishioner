import {
    Church,
    ClipboardCheck,
    LayoutGrid,
    ScrollText,
    Settings,
    Users,
} from '@/components/ui/icon';
import { mainNavigation } from '@/lib/navigation';
import type { NavItem } from '@/types';

const icons: Record<string, NavItem['icon']> = {
    'nav.dashboard': LayoutGrid,
    'nav.approvals': ClipboardCheck,
    'nav.accounts': Users,
    'nav.parishes': Church,
    'nav.audit': ScrollText,
    'nav.tenant_settings': Settings,
};

/** The main navigation with its icons, for the sidebar and the header. */
export function mainNavItems(permissions: readonly string[]): NavItem[] {
    return mainNavigation(permissions).map((item) => ({
        ...item,
        icon: icons[item.title],
    }));
}
