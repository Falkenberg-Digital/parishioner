import { describe, expect, it } from 'vitest';
import {
    mainNavigation,
    mainNavigationGroups,
    messageNavigation,
} from './navigation';

const titles = (permissions: string[]) =>
    mainNavigation(permissions).map((item) => item.title);

const grouped = (permissions: string[]) =>
    mainNavigationGroups(permissions).map((group) => [
        group.label,
        group.items.map((item) => item.title),
    ]);

describe('mainNavigation @NFR-SEC-015', () => {
    it('offers the administration only to an account that administers the tenant', () => {
        expect(titles([])).toEqual([
            'nav.bookings',
            'nav.calendar',
            'nav.lists',
            'nav.directory',
            'nav.absences',
            'nav.posts',
        ]);
        expect(titles(['bookings.create'])).toEqual([
            'nav.bookings',
            'nav.calendar',
            'nav.lists',
            'nav.directory',
            'nav.absences',
            'nav.posts',
        ]);
        expect(titles(['tenant.administer'])).toEqual([
            'nav.bookings',
            'nav.calendar',
            'nav.lists',
            'nav.directory',
            'nav.absences',
            'nav.posts',
            'nav.publication_areas',
            'nav.print_channels',
            'nav.info_monitors',
            'nav.parishes',
            'nav.person_groups',
            'nav.staff_groups',
            'nav.catalogs',
            'nav.holidays',
            'nav.criteria',
            'nav.list_groups',
            'nav.colours',
            'nav.accounts',
            'nav.personal_pages',
            'nav.audit',
            'nav.tenant_settings',
        ]);

        const urls = mainNavigation(['tenant.administer']).map(
            (item) => (item.href as { url: string }).url,
        );
        expect(urls.slice(3)).toEqual([
            '/people',
            '/absences',
            '/posts',
            '/admin/publication-areas',
            '/admin/print-channels',
            '/admin/info-monitors',
            '/admin/parishes',
            '/admin/person-groups',
            '/admin/staff-groups',
            '/admin/catalogs',
            '/admin/holidays',
            '/admin/criteria',
            '/admin/list-groups',
            '/admin/colours',
            '/admin/accounts',
            '/admin/personal-pages',
            '/admin/audit',
            '/admin/settings',
        ]);
    });

    it('offers the bookings to every account', () => {
        expect(mainNavigation([])[0].href).toMatchObject({ url: '/bookings' });
    });

    it('offers the resource catalog to an account that maintains rooms and equipment', () => {
        expect(titles(['resources.maintain'])).toEqual([
            'nav.bookings',
            'nav.calendar',
            'nav.lists',
            'nav.directory',
            'nav.absences',
            'nav.posts',
            'nav.resources',
        ]);
        expect(mainNavigation(['resources.maintain'])[6].href).toMatchObject({
            url: '/resources',
        });
    });

    it('offers the approval queue to an account that approves rooms or equipment @FR-BKG-021', () => {
        for (const permission of ['rooms.approve', 'equipment.approve']) {
            expect(titles([permission])).toEqual([
                'nav.bookings',
                'nav.calendar',
                'nav.lists',
                'nav.approvals',
                'nav.directory',
                'nav.absences',
                'nav.posts',
            ]);
        }
        expect(mainNavigation(['rooms.approve'])[3].href).toMatchObject({
            url: '/approvals',
        });
    });
});

describe('mainNavigationGroups @NFR-SEC-015', () => {
    it('shows an account without permissions the schedule only', () => {
        expect(grouped([])).toEqual([
            ['nav.schedule', ['nav.bookings', 'nav.calendar', 'nav.lists']],
            ['nav.people', ['nav.directory', 'nav.absences']],
            ['nav.publishing', ['nav.posts']],
        ]);
    });

    it('puts the approvals into the schedule', () => {
        expect(grouped(['rooms.approve'])).toEqual([
            [
                'nav.schedule',
                ['nav.bookings', 'nav.calendar', 'nav.lists', 'nav.approvals'],
            ],
            ['nav.people', ['nav.directory', 'nav.absences']],
            ['nav.publishing', ['nav.posts']],
        ]);
    });

    it('shows the set-up group to an account that maintains resources, without the access group', () => {
        expect(grouped(['resources.maintain'])).toEqual([
            ['nav.schedule', ['nav.bookings', 'nav.calendar', 'nav.lists']],
            ['nav.people', ['nav.directory', 'nav.absences']],
            ['nav.publishing', ['nav.posts']],
            ['nav.setup', ['nav.resources']],
        ]);
    });

    it('groups the administration into publishing, set-up and access and audit', () => {
        expect(grouped(['tenant.administer', 'resources.maintain'])).toEqual([
            ['nav.schedule', ['nav.bookings', 'nav.calendar', 'nav.lists']],
            ['nav.people', ['nav.directory', 'nav.absences']],
            [
                'nav.publishing',
                [
                    'nav.posts',
                    'nav.publication_areas',
                    'nav.print_channels',
                    'nav.info_monitors',
                ],
            ],
            [
                'nav.setup',
                [
                    'nav.resources',
                    'nav.parishes',
                    'nav.person_groups',
                    'nav.staff_groups',
                    'nav.catalogs',
                    'nav.holidays',
                    'nav.criteria',
                    'nav.list_groups',
                    'nav.colours',
                ],
            ],
            [
                'nav.access',
                [
                    'nav.accounts',
                    'nav.personal_pages',
                    'nav.audit',
                    'nav.tenant_settings',
                ],
            ],
        ]);
    });
});

describe('favourite lists in the navigation @FR-LST-021', () => {
    const favourites = [
        { id: 7, name: 'Advent' },
        { id: 9, name: 'nav.search' },
    ];

    it('follow the schedule under the names they were given', () => {
        const groups = mainNavigationGroups([], favourites);

        expect(groups.map((group) => group.label)).toEqual([
            'nav.schedule',
            'nav.favourites',
            'nav.people',
            'nav.publishing',
        ]);
        expect(groups[1].items).toMatchObject([
            { title: 'Advent', literal: true, href: { url: '/lists/7' } },
            // A name is never read as a translation key.
            { title: 'nav.search', literal: true, href: { url: '/lists/9' } },
        ]);
        expect(mainNavigation([], favourites)).toHaveLength(8);
    });

    it('add no group for an account without a favourite', () => {
        expect(grouped([])).toEqual([
            ['nav.schedule', ['nav.bookings', 'nav.calendar', 'nav.lists']],
            ['nav.people', ['nav.directory', 'nav.absences']],
            ['nav.publishing', ['nav.posts']],
        ]);
    });
});

describe('messageNavigation @FR-NTF-013 @FR-NTF-024 @FR-NTF-027 @INT-EXP-020', () => {
    it('leads to the inbox, the release notes and the exports, with the counts above zero only', () => {
        const group = messageNavigation({
            notices: 3,
            releaseNotes: 0,
            exports: 2,
        });

        expect(group.label).toBe('nav.messages');
        expect(
            group.items.map((item) => [
                item.title,
                (item.href as { url: string }).url,
                item.count,
            ]),
        ).toEqual([
            ['nav.inbox', '/inbox', 3],
            ['nav.release_notes', '/release-notes', undefined],
            ['nav.exports', '/exports', 2],
        ]);
        expect('count' in group.items[1]).toBe(false);
        expect(messageNavigation(null).items.map((item) => item.count)).toEqual(
            [undefined, undefined, undefined],
        );
        expect(
            messageNavigation({
                notices: 0,
                releaseNotes: 1,
                exports: 0,
            }).items.map((item) => item.count),
        ).toEqual([undefined, 1, undefined]);
    });
});
