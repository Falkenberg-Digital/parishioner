import { index as accounts } from '@/routes/admin/accounts';
import { index as audit } from '@/routes/admin/audit';
import { index as catalogs } from '@/routes/admin/catalogs';
import { index as colours } from '@/routes/admin/colours';
import { index as criteria } from '@/routes/admin/criteria';
import { index as holidays } from '@/routes/admin/holidays';
import { index as listGroups } from '@/routes/admin/list-groups';
import { index as parishes } from '@/routes/admin/parishes';
import { index as personGroups } from '@/routes/admin/person-groups';
import { index as infoMonitors } from '@/routes/admin/info-monitors';
import { index as personalPages } from '@/routes/admin/personal-pages';
import { index as printChannels } from '@/routes/admin/print-channels';
import { index as publicationAreas } from '@/routes/admin/publication-areas';
import { edit as tenantSettings } from '@/routes/admin/settings';
import { index as staffGroups } from '@/routes/admin/staff-groups';
import { index as absences } from '@/routes/absences';
import { index as approvals } from '@/routes/approvals';
import { index as bookings } from '@/routes/bookings';
import { index as calendar } from '@/routes/calendar';
import { index as lists, show as list } from '@/routes/lists';
import { index as inbox } from '@/routes/inbox';
import { index as people } from '@/routes/people';
import { index as posts } from '@/routes/posts';
import { index as exportsIndex } from '@/routes/exports';
import { index as releaseNotes } from '@/routes/release-notes';
import { index as resources } from '@/routes/resources';
import type { NavItem } from '@/types';

/** One labelled block of the main navigation; `label` is null for entries without a heading. */
export type NavGroup = { label: string | null; items: NavItem[] };

/** A list the account marked as a favourite, by the name the account reads. */
export type FavouriteList = { id: number; name: string };

/**
 * The main navigation for an account holding `permissions`, grouped by kind of work (ADR-0073),
 * without icons: an entry appears only when the account may use what it leads to (NFR-SEC-015),
 * and a group only when it has an entry; the server checks every request again. The account's
 * favourite lists follow the schedule under their own names (FR-LST-021).
 */
export function mainNavigationGroups(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
): NavGroup[] {
    const may = (permission: string): boolean =>
        permissions.includes(permission);
    const administers = may('tenant.administer');

    const schedule: NavItem[] = [
        { title: 'nav.bookings', href: bookings() },
        { title: 'nav.calendar', href: calendar() },
        { title: 'nav.lists', href: lists() },
    ];

    // The people a tenant works with: the directory and the absences for every account (ADR-0092,
    // ADR-0093); the absence view shows each account only what it may read.
    const peopleGroup: NavItem[] = [
        { title: 'nav.directory', href: people() },
        { title: 'nav.absences', href: absences() },
    ];

    if (may('rooms.approve') || may('equipment.approve')) {
        schedule.push({ title: 'nav.approvals', href: approvals() });
    }

    const setUp: NavItem[] = [];

    if (may('resources.maintain')) {
        setUp.push({ title: 'nav.resources', href: resources() });
    }

    if (administers) {
        setUp.push(
            { title: 'nav.parishes', href: parishes() },
            { title: 'nav.person_groups', href: personGroups() },
            { title: 'nav.staff_groups', href: staffGroups() },
            { title: 'nav.catalogs', href: catalogs() },
            { title: 'nav.holidays', href: holidays() },
            { title: 'nav.criteria', href: criteria() },
            { title: 'nav.list_groups', href: listGroups() },
            { title: 'nav.colours', href: colours() },
        );
    }

    // The news posts for every account, which reads them; only manage news changes them (ADR-0099 item 6).
    const publishing: NavItem[] = [
        { title: 'nav.posts', href: posts() },
        ...(administers
            ? [
                  { title: 'nav.publication_areas', href: publicationAreas() },
                  { title: 'nav.print_channels', href: printChannels() },
                  { title: 'nav.info_monitors', href: infoMonitors() },
              ]
            : []),
    ];

    const access: NavItem[] = administers
        ? [
              { title: 'nav.accounts', href: accounts() },
              { title: 'nav.personal_pages', href: personalPages() },
              { title: 'nav.audit', href: audit() },
              { title: 'nav.tenant_settings', href: tenantSettings() },
          ]
        : [];

    return [
        { label: 'nav.schedule', items: schedule },
        {
            label: 'nav.favourites',
            items: favourites.map((favourite) => ({
                title: favourite.name,
                literal: true,
                href: list(favourite.id),
            })),
        },
        { label: 'nav.people', items: peopleGroup },
        { label: 'nav.publishing', items: publishing },
        { label: 'nav.setup', items: setUp },
        { label: 'nav.access', items: access },
    ].filter((group) => group.items.length > 0);
}

/** The same entries as one flat list, for the header. */
export function mainNavigation(
    permissions: readonly string[],
    favourites: readonly FavouriteList[] = [],
): NavItem[] {
    return mainNavigationGroups(permissions, favourites).flatMap(
        (group) => group.items,
    );
}

/**
 * What waits for the account: unread notices, unseen release notes (ADR-0096 items 7 and 14) and
 * exports ready to download (ADR-0103 item 6).
 */
export type Waiting = {
    notices: number;
    releaseNotes: number;
    exports: number;
};

/**
 * The account's messages, for every signed-in account: the inbox with the number of unread notices
 * (FR-NTF-013), the release notes with the number not yet seen (FR-NTF-027) and the exports with
 * the number ready and not yet downloaded (INT-EXP-020). A count of zero is left out rather than
 * shown as zero.
 */
export function messageNavigation(waiting: Waiting | null): NavGroup {
    const counted = (count: number | undefined): { count?: number } =>
        count !== undefined && count > 0 ? { count } : {};

    return {
        label: 'nav.messages',
        items: [
            { title: 'nav.inbox', href: inbox(), ...counted(waiting?.notices) },
            {
                title: 'nav.release_notes',
                href: releaseNotes(),
                ...counted(waiting?.releaseNotes),
            },
            {
                title: 'nav.exports',
                href: exportsIndex(),
                ...counted(waiting?.exports),
            },
        ],
    };
}
