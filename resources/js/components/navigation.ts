import {
    Calendar,
    CalendarOff,
    CalendarPlus,
    Church,
    ClipboardCheck,
    Contact,
    DoorOpen,
    FileDown,
    Folders,
    IdCard,
    Inbox,
    Library,
    List,
    ListFilter,
    Megaphone,
    MonitorPlay,
    Newspaper,
    NotebookPen,
    Palette,
    Printer,
    ScrollText,
    Settings,
    Star,
    TreePalm,
    UserCog,
    Users,
    UsersRound,
} from '@/components/ui/icon';
import {
    mainNavigation,
    mainNavigationGroups,
    messageNavigation,
} from '@/lib/navigation';
import type { FavouriteList, NavGroup, Waiting } from '@/lib/navigation';
import type { NavItem } from '@/types';

// Every entry has an icon, so the menu reads evenly and the collapsed sidebar stays usable. The
// favourite lists share one: their names are the user's own.
const icons: Record<string, NavItem['icon']> = {
    'nav.bookings': CalendarPlus,
    'nav.calendar': Calendar,
    'nav.lists': List,
    'nav.approvals': ClipboardCheck,
    'nav.posts': NotebookPen,
    'nav.publication_areas': Megaphone,
    'nav.print_channels': Printer,
    'nav.info_monitors': MonitorPlay,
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
    'nav.colours': Palette,
    'nav.accounts': Users,
    'nav.personal_pages': IdCard,
    'nav.audit': ScrollText,
    'nav.tenant_settings': Settings,
    'nav.inbox': Inbox,
    'nav.release_notes': Newspaper,
    'nav.exports': FileDown,
};

function withIcon(item: NavItem): NavItem {
    return { ...item, icon: item.literal ? Star : icons[item.title] };
}

/** The main navigation with its icons as one flat list, for the header. */
export function mainNavItems(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
    waiting: Waiting | null = null,
): NavItem[] {
    return [
        ...mainNavigation(permissions, favourites),
        ...messageNavigation(waiting).items,
    ].map(withIcon);
}

/** The main navigation with its icons, in groups, for the sidebar. */
export function mainNavGroups(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
    waiting: Waiting | null = null,
): NavGroup[] {
    return [
        messageNavigation(waiting),
        ...mainNavigationGroups(permissions, favourites),
    ].map((group) => ({
        ...group,
        items: group.items.map(withIcon),
    }));
}
