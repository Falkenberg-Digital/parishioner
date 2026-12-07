import {
    Church,
    ClipboardCheck,
    ScrollText,
    Settings,
    Users,
} from '@/components/ui/icon';
import { mainNavigation, mainNavigationGroups } from '@/lib/navigation';
import type { FavouriteList, NavGroup } from '@/lib/navigation';
import type { NavItem } from '@/types';

const icons: Record<string, NavItem['icon']> = {
    'nav.approvals': ClipboardCheck,
    'nav.accounts': Users,
    'nav.parishes': Church,
    'nav.audit': ScrollText,
    'nav.tenant_settings': Settings,
};

function withIcon(item: NavItem): NavItem {
    return { ...item, icon: item.literal ? undefined : icons[item.title] };
}

/** The main navigation with its icons as one flat list, for the header. */
export function mainNavItems(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
): NavItem[] {
    return mainNavigation(permissions, favourites).map(withIcon);
}

/** The main navigation with its icons, in groups, for the sidebar. */
export function mainNavGroups(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
): NavGroup[] {
    return mainNavigationGroups(permissions, favourites).map((group) => ({
        ...group,
        items: group.items.map(withIcon),
    }));
}
