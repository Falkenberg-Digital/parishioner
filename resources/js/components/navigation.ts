import {
    Calendar,
    CalendarOff,
    CalendarPlus,
    Church,
    ClipboardCheck,
    Contact,
    DoorOpen,
    Folders,
    IdCard,
    Library,
    List,
    ListFilter,
    Megaphone,
    ScrollText,
    Settings,
    Star,
    TreePalm,
    UserCog,
    Users,
    UsersRound,
} from '@/components/ui/icon';
import { mainNavigation, mainNavigationGroups } from '@/lib/navigation';
import type { FavouriteList, NavGroup } from '@/lib/navigation';
import type { NavItem } from '@/types';

// Every entry has an icon, so the menu reads evenly and the collapsed sidebar stays usable. The
// favourite lists share one: their names are the user's own.
const icons: Record<string, NavItem['icon']> = {
    'nav.bookings': CalendarPlus,
    'nav.calendar': Calendar,
    'nav.lists': List,
    'nav.approvals': ClipboardCheck,
    'nav.publication_areas': Megaphone,
    'nav.resources': DoorOpen,
    'nav.parishes': Church,
    'nav.directory': Contact,
    'nav.person_groups': UsersRound,
    'nav.absences': CalendarOff,
    'nav.staff_groups': UserCog,
    'nav.catalogs': Library,
    'nav.holidays': TreePalm,
    'nav.criteria': ListFilter,
    'nav.list_groups': Folders,
    'nav.accounts': Users,
    'nav.personal_pages': IdCard,
    'nav.audit': ScrollText,
    'nav.tenant_settings': Settings,
};

function withIcon(item: NavItem): NavItem {
    return { ...item, icon: item.literal ? Star : icons[item.title] };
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
