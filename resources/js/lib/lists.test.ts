import { describe, expect, it } from 'vitest';
import {
    archivedCount,
    collapsedGroups,
    listPayload,
    moved,
    nextUnused,
    rememberCollapsed,
    shownGroups,
    toggled,
} from './lists';
import type { CatalogueGroup, CatalogueList } from './lists';

const list = (
    id: number,
    name: string,
    archived: boolean = false,
): CatalogueList => ({
    id,
    name,
    description: null,
    kinds: ['event'],
    count: 0,
    changed: null,
    owner: null,
    builtIn: false,
    visibility: 'all_users',
    hidden: false,
    archived,
    changeable: true,
    favourite: false,
    main: false,
    light: null,
});

const groups: CatalogueGroup[] = [
    {
        id: 1,
        name: 'Liturgy',
        lists: [
            list(1, 'Old masses', true),
            list(2, 'Masses'),
            list(3, 'Vespers'),
        ],
    },
    { id: 2, name: 'Rentals', lists: [list(4, 'Hall rentals')] },
    { id: 3, name: 'Archive', lists: [list(5, 'Gone', true)] },
];

const names = (shown: CatalogueGroup[]): [string, string[]][] =>
    shown.map((group) => [group.name, group.lists.map((entry) => entry.name)]);

describe('shownGroups @FR-LST-032 @FR-LST-033 @FR-LST-039 @FR-LST-040', () => {
    it('hides archived lists, and a group that has no other', () => {
        expect(names(shownGroups(groups, '', false))).toEqual([
            ['Liturgy', ['Masses', 'Vespers']],
            ['Rentals', ['Hall rentals']],
        ]);
    });

    it('shows archived lists last in their group when asked', () => {
        expect(names(shownGroups(groups, '', true))).toEqual([
            ['Liturgy', ['Masses', 'Vespers', 'Old masses']],
            ['Rentals', ['Hall rentals']],
            ['Archive', ['Gone']],
        ]);
    });

    it('narrows by the name of a list, without regard to case', () => {
        expect(names(shownGroups(groups, '  MASS ', true))).toEqual([
            ['Liturgy', ['Masses', 'Old masses']],
        ]);
        expect(shownGroups(groups, 'nothing', true)).toEqual([]);
        // Clearing the search gives back the whole catalogue.
        expect(shownGroups(groups, ' ', false)).toEqual(
            shownGroups(groups, '', false),
        );
    });

    it('keeps every list of a group whose name matches', () => {
        expect(names(shownGroups(groups, 'rent', false))).toEqual([
            ['Rentals', ['Hall rentals']],
        ]);
        expect(names(shownGroups(groups, 'litur', false))).toEqual([
            ['Liturgy', ['Masses', 'Vespers']],
        ]);
    });
});

describe('archivedCount @FR-LST-040', () => {
    it('counts the archived lists of all groups', () => {
        expect(archivedCount(groups)).toBe(2);
        expect(archivedCount([])).toBe(0);
    });
});

describe('toggled', () => {
    it('adds an id once and takes it away', () => {
        expect(toggled([1, 2], 3, true)).toEqual([1, 2, 3]);
        expect(toggled([1, 2], 2, true)).toEqual([1, 2]);
        expect(toggled([1, 2], 1, false)).toEqual([2]);
        expect(toggled([1], 5, false)).toEqual([1]);
    });
});

describe('collapsed groups @FR-LST-032', () => {
    it('are remembered for the browser session', () => {
        const kept = new Map<string, string>();
        const storage = {
            getItem: (key: string) => kept.get(key) ?? null,
            setItem: (key: string, value: string) => void kept.set(key, value),
        };

        expect(collapsedGroups(storage)).toEqual([]);
        rememberCollapsed(storage, [3, 1]);
        expect(collapsedGroups(storage)).toEqual([3, 1]);
    });

    it('start empty when nothing usable is stored', () => {
        expect(collapsedGroups(undefined)).toEqual([]);
        expect(collapsedGroups({ getItem: () => 'not json' })).toEqual([]);
        expect(collapsedGroups({ getItem: () => '{"a":1}' })).toEqual([]);
        expect(collapsedGroups({ getItem: () => '[1,"2",3.5,4]' })).toEqual([
            1, 4,
        ]);
    });

    it('survive a browser that refuses the storage', () => {
        expect(() =>
            rememberCollapsed(
                {
                    setItem: () => {
                        throw new Error('refused');
                    },
                },
                [1],
            ),
        ).not.toThrow();
        expect(() => rememberCollapsed(undefined, [1])).not.toThrow();
    });
});

describe('listPayload @FR-LST-001 @FR-LST-005', () => {
    const form = (fields: Record<string, string>): FormData => {
        const data = new FormData();

        Object.entries(fields).forEach(([key, value]) => data.set(key, value));

        return data;
    };

    it('sends the named fields, the kinds and the rows with their linkage', () => {
        const payload = listPayload(
            form({
                name: 'Advent',
                description: 'All of it',
                group: '4',
                visibility: 'private',
                owner: '9',
                print_channel: '2',
                'translations[de]': 'Adventszeit',
                'translations[fr]': '',
                colour: 'rooms',
                other: 'ignored',
            }),
            ['event'],
            [
                {
                    a: 'title',
                    o: 'contains',
                    l: 'and',
                    v: [' Advent '],
                    r: null,
                },
                {
                    a: 'status',
                    o: 'is_one_of',
                    l: 'prioritised_or',
                    v: ['planned', ''],
                    r: '',
                },
                {
                    a: 'topic',
                    o: 'is_empty',
                    l: 'or',
                    v: ['left over'],
                    r: null,
                },
                {
                    a: 'roles',
                    o: 'contains_any_of',
                    l: 'and',
                    v: ['3'],
                    r: '7',
                },
            ],
            [
                { a: 'start', label: '', width: '' },
                { a: 'title', label: ' Occasion ', width: 'wide' },
            ],
            [
                { a: 'rooms', d: 'desc' },
                { a: 'start', d: 'asc' },
            ],
        );

        expect(payload).toEqual({
            name: 'Advent',
            description: 'All of it',
            group: 4,
            visibility: 'private',
            owner: 9,
            print_channel: 2,
            kinds: ['event'],
            rows: [
                { a: 'title', o: 'contains', l: 'and', v: ['Advent'], r: null },
                {
                    a: 'status',
                    o: 'is_one_of',
                    l: 'prioritised_or',
                    v: ['planned'],
                    r: null,
                },
                { a: 'topic', o: 'is_empty', l: 'or', v: [], r: null },
                {
                    a: 'roles',
                    o: 'contains_any_of',
                    l: 'and',
                    v: ['3'],
                    r: '7',
                },
            ],
            columns: [
                { a: 'start', label: '', width: '' },
                { a: 'title', label: 'Occasion', width: 'wide' },
            ],
            sort: [
                { a: 'rooms', d: 'desc' },
                { a: 'start', d: 'asc' },
            ],
            colour: 'rooms',
            translations: { de: 'Adventszeit', fr: '' },
        });
    });

    it('sends no group, no owner and no print channel when none is chosen', () => {
        const payload = listPayload(
            form({ name: 'Plain', group: '', visibility: 'all_users' }),
            [],
            [],
            [],
            [],
        );

        expect(payload).toMatchObject({
            columns: [],
            sort: [],
            description: '',
            group: null,
            owner: null,
            print_channel: null,
            kinds: [],
            rows: [],
            translations: {},
        });
    });
});

describe('the columns of a list in its editor @FR-LST-012', () => {
    it('moves a column and leaves the list alone for a move out of it', () => {
        expect(moved(['a', 'b', 'c'], 0, 1)).toEqual(['b', 'a', 'c']);
        expect(moved(['a', 'b', 'c'], 2, 0)).toEqual(['c', 'a', 'b']);
        expect(moved(['a', 'b', 'c'], 1, 2)).toEqual(['a', 'c', 'b']);
        expect(moved(['a', 'b', 'c'], 0, -1)).toEqual(['a', 'b', 'c']);
        expect(moved(['a', 'b', 'c'], 2, 3)).toEqual(['a', 'b', 'c']);
        expect(moved(['a', 'b', 'c'], 5, 0)).toEqual(['a', 'b', 'c']);
    });

    it('proposes an attribute that is not used yet', () => {
        const offered = [
            { name: 'start', label: 'Start', sortable: true },
            { name: 'title', label: 'Title', sortable: true },
        ];

        expect(nextUnused(offered, [])).toBe('start');
        expect(nextUnused(offered, ['start'])).toBe('title');
        expect(nextUnused(offered, ['start', 'title'])).toBe('start');
        expect(nextUnused([], [])).toBe('');
    });
});
