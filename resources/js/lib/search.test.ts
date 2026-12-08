import { describe, expect, it } from 'vitest';
import {
    inserted,
    offeredFor,
    relativeDate,
    relativeDays,
    rowFor,
    rowSummary,
    searchQuery,
    segments,
    valueCount,
    withOperator,
    without,
} from './search';
import type { SearchCriterion, SearchRow } from './search';

const entry = (
    name: string,
    type: string,
    operators: string[],
    kinds: string[] = ['event', 'rental', 'blocked_period'],
    choices: string | null = null,
): SearchCriterion => ({
    name,
    label: name.toUpperCase(),
    section: 'texts',
    type,
    operators,
    kinds,
    choices,
});

const title = entry('title', 'text', ['contains', 'equals', 'is_empty']);
const start = entry('start', 'datetime', ['on', 'before', 'between']);
const status = entry('status', 'enum', ['is_one_of'], ['event'], 'status');
const rooms = entry(
    'rooms',
    'reference_list',
    ['contains_any_of'],
    undefined,
    'room',
);
const row = (values: Partial<SearchRow>): SearchRow => ({
    a: 'title',
    o: 'contains',
    l: 'and',
    v: [],
    r: null,
    ...values,
});

describe('the rows of an ad-hoc search', () => {
    it('knows how many values an operator takes @FR-SRC-006 @FR-SRC-020', () => {
        expect(valueCount('is_empty')).toBe('none');
        expect(valueCount('is_true')).toBe('none');
        expect(valueCount('between')).toBe('two');
        expect(valueCount('contains_all_of')).toBe('many');
        expect(valueCount('is_none_of')).toBe('many');
        expect(valueCount('before')).toBe('one');
    });

    it('starts a row with the first operator of its attribute and empty values @FR-SRC-006', () => {
        expect(rowFor(title)).toEqual(row({ v: [''] }));
        expect(rowFor(status)).toEqual(row({ a: 'status', o: 'is_one_of' }));
        expect(rowFor(entry('odd', 'text', []))).toEqual(
            row({ a: 'odd', o: '', v: [''] }),
        );
    });

    it('keeps the values of a row only while the operator takes as many @FR-SRC-006', () => {
        const held = row({ a: 'start', o: 'on', v: ['2026-12-20'] });

        expect(withOperator(held, 'before').v).toEqual(['2026-12-20']);
        expect(withOperator(held, 'between')).toEqual({
            ...held,
            o: 'between',
            v: ['', ''],
        });
        expect(withOperator(held, 'is_empty').v).toEqual([]);
        expect(
            withOperator(
                row({ a: 'status', o: 'is_one_of', v: ['planned'] }),
                'is_none_of',
            ).v,
        ).toEqual(['planned']);
    });

    it('offers an attribute for at least one of the selected kinds @FR-SRC-007 @FR-LST-009', () => {
        const fee = entry('fee', 'money', ['equals'], ['rental']);
        const reason = entry(
            'reason',
            'text',
            ['contains'],
            ['blocked_period'],
        );
        const all = [title, status, rooms];

        expect(offeredFor(all, ['rental'])).toEqual([title, rooms]);
        expect(offeredFor([...all, fee, reason], ['rental'])).toEqual([
            title,
            rooms,
            fee,
        ]);
        expect(offeredFor([...all, fee, reason], ['blocked_period'])).toEqual([
            title,
            rooms,
            reason,
        ]);
        expect(offeredFor(all, ['rental', 'event'])).toEqual(all);
        expect(offeredFor(all, [])).toEqual([]);
    });

    it('inserts and removes a row without touching the others @FR-SRC-004', () => {
        const [first, second, between] = [
            row({ v: ['a'] }),
            row({ v: ['b'] }),
            row({ v: ['c'] }),
        ];

        expect(inserted([first, second], 1, between)).toEqual([
            first,
            between,
            second,
        ]);
        expect(inserted([first], 1, second)).toEqual([first, second]);
        expect(inserted([], 0, first)).toEqual([first]);
        expect(without([first, between, second], 1)).toEqual([first, second]);
        expect(without([first], 0)).toEqual([]);
    });

    it('reads and writes a day relative to today', () => {
        expect(relativeDays('today')).toBe(0);
        expect(relativeDays('today+14')).toBe(14);
        expect(relativeDays('today-3')).toBe(-3);
        expect(relativeDays('2026-12-20')).toBeNull();
        expect(relativeDays('today+')).toBeNull();
        expect(relativeDays('')).toBeNull();
        expect(relativeDate(0)).toBe('today');
        expect(relativeDate(7)).toBe('today+7');
        expect(relativeDate(-2.9)).toBe('today-2');
        expect(relativeDate(Number.NaN)).toBe('today');
    });
});

describe('the address of an ad-hoc search @FR-SRC-018', () => {
    const decoded = (query: string) => decodeURIComponent(query);

    it('is empty for the search nobody has changed', () => {
        expect(
            searchQuery({
                kinds: ['rental', 'event', 'blocked_period'],
                rows: [],
            }),
        ).toBe('');
    });

    it('names kinds, rows with their linkage, values and role @FR-SRC-005', () => {
        const query = searchQuery({
            kinds: ['rental', 'event'],
            rows: [
                row({ l: 'or', v: [' Advent & more '] }),
                row({
                    a: 'start',
                    o: 'between',
                    l: 'or',
                    v: ['2026-12-01', 'today+7'],
                }),
                row({ a: 'topic', o: 'is_empty', v: ['left over'] }),
                row({
                    a: 'role_assignment',
                    o: 'contains_any_of',
                    v: ['4', '9'],
                    r: '2',
                }),
            ],
        });

        expect(decoded(query)).toBe(
            'kinds=event,rental&c[0][a]=title&c[0][o]=contains&c[0][v][0]=Advent & more' +
                '&c[1][a]=start&c[1][o]=between&c[1][l]=or&c[1][v][0]=2026-12-01&c[1][v][1]=today+7' +
                '&c[2][a]=topic&c[2][o]=is_empty' +
                '&c[3][a]=role_assignment&c[3][o]=contains_any_of&c[3][v][0]=4&c[3][v][1]=9&c[3][r]=2',
        );
        // Nothing of the address can be mistaken for a separator.
        expect(query).toContain('Advent%20%26%20more');
        expect(query).toContain('today%2B7');
    });

    it('leaves out a value that is empty', () => {
        const blank = row({ a: 'start', o: 'between', v: [' ', '2026-12-01'] });

        expect(
            decoded(
                searchQuery({
                    kinds: ['event', 'rental', 'blocked_period'],
                    rows: [blank],
                }),
            ),
        ).toBe('c[0][a]=start&c[0][o]=between&c[0][v][0]=2026-12-01');
    });

    it('writes a number a field handed over as a number', () => {
        const typed = row({
            a: 'duration',
            o: 'longer_than',
            v: [90 as unknown as string],
        });

        expect(
            decoded(
                searchQuery({
                    kinds: ['event'],
                    rows: [typed],
                }),
            ),
        ).toBe(
            'kinds=event&c[0][a]=duration&c[0][o]=longer_than&c[0][v][0]=90',
        );
    });
});

describe('the summary of a row @FR-SRC-016', () => {
    const choices = {
        status: [{ value: 'planned', label: 'Planned' }],
        room: [{ value: 7, label: 'STM-SAAL Saal' }],
        role: [{ value: 2, label: 'Organist' }],
    };
    const translate = (key: string) => `<${key.split('.').pop()}>`;
    const all = [title, start, status, rooms];

    it('names attribute, operator and values by their labels', () => {
        expect(
            rowSummary(row({ v: ['Advent'] }), all, choices, translate),
        ).toBe('TITLE <contains> Advent');
        expect(
            rowSummary(
                row({ a: 'status', o: 'is_one_of', v: ['planned', 'gone'] }),
                all,
                choices,
                translate,
            ),
        ).toBe('STATUS <is_one_of> Planned, gone');
        expect(
            rowSummary(
                row({ a: 'rooms', o: 'contains_any_of', v: ['7'], r: '2' }),
                all,
                choices,
                translate,
            ),
        ).toBe('ROOMS <contains_any_of> STM-SAAL Saal, Organist');
        expect(
            rowSummary(
                row({ a: 'rooms', o: 'contains_any_of', v: ['8'], r: '5' }),
                all,
                {},
                translate,
            ),
        ).toBe('ROOMS <contains_any_of> 8, 5');
    });

    it('leaves out the values of an operator that takes none and names an unknown attribute as it stands', () => {
        expect(
            rowSummary(
                row({ o: 'is_empty', v: ['x'] }),
                all,
                choices,
                translate,
            ),
        ).toBe('TITLE <is_empty>');
        expect(
            rowSummary(
                row({ a: 'mood', o: 'equals', v: ['calm'] }),
                all,
                choices,
                translate,
            ),
        ).toBe('mood <equals> calm');
    });
});

describe('segments @FR-LST-006 @FR-LST-007', () => {
    const linked = (...linkages: string[]): SearchRow[] =>
        linkages.map((l) => ({
            a: 'title',
            o: 'contains',
            l,
            v: ['x'],
            r: null,
        }));

    it('lets every row stand alone while none is prioritised', () => {
        expect(segments(linked('and', 'or', 'and'))).toEqual([
            { from: 0, to: 1, group: null },
            { from: 1, to: 2, group: null },
            { from: 2, to: 3, group: null },
        ]);
        expect(segments([])).toEqual([]);
    });

    it('joins a row and the prioritised rows after it into one numbered group', () => {
        expect(
            segments(
                linked(
                    'and',
                    'prioritised_or',
                    'prioritised_and',
                    'or',
                    'and',
                    'prioritised_and',
                ),
            ),
        ).toEqual([
            { from: 0, to: 3, group: 1 },
            { from: 3, to: 4, group: null },
            { from: 4, to: 6, group: 2 },
        ]);
    });

    it('ignores the linkage of the first row', () => {
        expect(segments(linked('prioritised_or', 'and'))).toEqual([
            { from: 0, to: 1, group: null },
            { from: 1, to: 2, group: null },
        ]);
    });
});
