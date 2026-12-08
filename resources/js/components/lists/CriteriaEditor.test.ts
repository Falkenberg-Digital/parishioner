import { fireEvent, render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import type { SearchCriterion, SearchRow } from '@/lib/search';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './CriteriaEditor.fixture.svelte';

const ALL = ['event', 'rental', 'blocked_period'];

const entry = (
    name: string,
    type: string,
    operators: string[],
    more: Partial<SearchCriterion> = {},
): SearchCriterion => ({
    name,
    label: name.toUpperCase(),
    section: 'texts',
    type,
    operators,
    kinds: ALL,
    choices: null,
    ...more,
});

const criteria = [
    entry('title', 'text', ['contains', 'is_empty']),
    entry('topic', 'text', ['contains'], { active: false }),
    entry('start', 'datetime', ['after', 'between'], {
        section: 'time_and_kind',
    }),
    entry('duration', 'duration', ['equals'], { section: 'time_and_kind' }),
    entry('status', 'enum', ['is_one_of'], {
        kinds: ['event'],
        choices: 'status',
    }),
    entry('role_assignment', 'reference_list', ['contains_any_of'], {
        choices: 'person',
    }),
];

const choices = {
    status: [
        { value: 'planned', label: 'Planned' },
        { value: 'confirmed', label: 'Confirmed' },
    ],
    person: [{ value: 4, label: 'Anna' }],
    role: [{ value: 7, label: 'Organist' }],
};

const row = (
    a: string,
    o: string,
    v: string[],
    l = 'and',
    r: string | null = null,
): SearchRow => ({ a, o, l, v, r });

function editor(rows: SearchRow[], more: Record<string, unknown> = {}) {
    const view = render(Fixture, {
        props: {
            criteria,
            choices,
            initialKinds: ALL,
            initialRows: rows,
            ...more,
        },
    });
    const all = (test: string) => [
        ...view.container.querySelectorAll<HTMLElement>(
            `[data-test="${test}"]`,
        ),
    ];
    const one = <T extends HTMLElement = HTMLElement>(
        test: string,
        position = 0,
    ) => all(test)[position] as T;
    const state = () =>
        JSON.parse(one('state').textContent ?? '') as {
            kinds: string[];
            rows: SearchRow[];
        };

    return { ...view, all, one, state };
}

describe('CriteriaEditor @FR-SRC-006 @FR-SRC-007 @FR-LST-005 @FR-LST-007', () => {
    it('shows the rows with the two linkages of a search and no linkage on the first row', async () => {
        const { container, all, one } = editor([
            row('title', 'contains', ['Advent']),
            row('title', 'is_empty', [], 'or'),
        ]);

        expect(all('search-row')).toHaveLength(2);
        expect(all('row-linkage')).toHaveLength(1);
        expect(
            [...one<HTMLSelectElement>('row-linkage').options].map(
                (option) => option.value,
            ),
        ).toEqual(['and', 'or']);
        expect(one<HTMLSelectElement>('row-linkage').value).toBe('or');
        expect(one<HTMLInputElement>('row-value').value).toBe('Advent');
        // An operator without a value shows no value field.
        expect(all('row-value')).toHaveLength(1);
        expect(all('priority-group')).toHaveLength(0);
        expect(all('no-rows')).toHaveLength(0);
        await expectNoAxeViolations(container);
    });

    it('frames the rows of a priority group under a numbered label', async () => {
        const { container, all, one } = editor(
            [
                row('title', 'contains', ['a']),
                row('title', 'contains', ['b'], 'prioritised_or'),
                row('title', 'contains', ['c']),
                row('title', 'contains', ['d'], 'prioritised_and'),
            ],
            { linkages: ['and', 'or', 'prioritised_and', 'prioritised_or'] },
        );

        expect(all('priority-group')).toHaveLength(2);
        expect(one('priority-group').textContent).toContain(
            'Priority group 1, evaluated first',
        );
        expect(one('priority-group', 1).getAttribute('aria-label')).toBe(
            'Priority group 2, evaluated first',
        );
        expect(
            one('priority-group').querySelectorAll('[data-test="search-row"]'),
        ).toHaveLength(2);
        expect(one<HTMLSelectElement>('row-linkage').options).toHaveLength(4);
        await expectNoAxeViolations(container);
    });

    it('names what the server refused on the kinds and on the row', () => {
        const { one, all } = editor(
            [row('title', 'contains', ['']), row('title', 'contains', ['x'])],
            {
                errors: {
                    kinds: 'Select a kind.',
                    'rows.1': 'Not for rentals.',
                },
            },
        );

        expect(one('kinds-error').textContent).toBe('Select a kind.');
        expect(all('row-error')).toHaveLength(1);
        expect(all('search-row')[1].textContent).toContain('Not for rentals.');
    });

    it('adds a row from the frequent criteria and the sections, inserts one above and removes one', async () => {
        const { all, one, state, container } = editor([]);

        expect(one('no-rows')).toBeTruthy();
        // A deactivated entry is not offered for a new row.
        await fireEvent.click(one('add-criterion'));
        expect(container.querySelector('[data-test="add-topic"]')).toBeNull();
        expect(
            all('common-criteria')[0].querySelectorAll('button'),
        ).toHaveLength(2);
        await fireEvent.click(one('common-title'));
        // The panel closes after a criterion is added.
        expect(all('add-panel')).toHaveLength(0);
        await fireEvent.click(one('add-criterion'));
        await fireEvent.input(one('add-search'), { target: { value: 'dur' } });
        await fireEvent.click(one('add-duration'));
        expect(state().rows).toEqual([
            row('title', 'contains', ['']),
            row('duration', 'equals', ['']),
        ]);

        await fireEvent.click(one('insert-row', 1));
        expect(state().rows.map((held) => held.a)).toEqual([
            'title',
            'title',
            'duration',
        ]);
        await fireEvent.click(one('remove-row', 0));
        await fireEvent.click(one('remove-row', 0));
        expect(state().rows).toEqual([row('duration', 'equals', [''])]);
        expect(one<HTMLInputElement>('row-value').type).toBe('number');
    });

    it('resets a row for another attribute and keeps its values for an operator that takes as many', async () => {
        const { one, all, state } = editor([
            row('title', 'contains', ['x']),
            row('title', 'contains', ['Advent'], 'or'),
        ]);

        await fireEvent.input(one('row-value', 1), {
            target: { value: 'Vesper' },
        });
        expect(state().rows[1].v).toEqual(['Vesper']);
        await fireEvent.change(one('row-operator', 1), {
            target: { value: 'is_empty' },
        });
        expect(state().rows[1]).toEqual(row('title', 'is_empty', [], 'or'));
        expect(all('row-value')).toHaveLength(1);
        // Another attribute starts with its first operator and no value, and keeps the linkage.
        await fireEvent.change(one('row-attribute', 1), {
            target: { value: 'start' },
        });
        expect(state().rows[1]).toEqual(row('start', 'after', [''], 'or'));
        await fireEvent.change(one('row-linkage'), {
            target: { value: 'and' },
        });
        expect(state().rows[1].l).toBe('and');
    });

    it('takes a date as fixed or relative to today, and a range as two values', async () => {
        const { one, all, state } = editor([
            row('start', 'after', ['']),
            row('start', 'between', ['2026-12-01', 'today+7']),
        ]);

        expect(one<HTMLInputElement>('row-value').type).toBe('datetime-local');
        expect(one<HTMLInputElement>('row-value', 1).type).toBe('date');
        expect(one<HTMLInputElement>('row-value', 2).value).toBe('7');
        await fireEvent.change(one('date-mode'), {
            target: { value: 'relative' },
        });
        expect(state().rows[0].v).toEqual(['today']);
        await fireEvent.change(one('row-value'), { target: { value: '-3' } });
        expect(state().rows[0].v).toEqual(['today-3']);
        await fireEvent.change(one('date-mode'), {
            target: { value: 'fixed' },
        });
        expect(state().rows[0].v).toEqual(['']);
        expect(all('date-mode')).toHaveLength(3);
        expect(all('search-row')[1].textContent).toContain('From');
        expect(all('search-row')[1].textContent).toContain('Until');
    });

    it('@FR-LST-009 chooses several values, a role, and offers only what applies to a selected kind', async () => {
        const { one, all, state, container } = editor([
            row('status', 'is_one_of', ['planned']),
            row('role_assignment', 'contains_any_of', []),
        ]);

        expect(
            all('row-choice').map((box) => (box as HTMLInputElement).checked),
        ).toEqual([true, false, false]);
        await fireEvent.click(one('row-choice', 1));
        await fireEvent.click(one('row-choice', 0));
        await fireEvent.click(one('row-choice', 2));
        expect(state().rows.map((held) => held.v)).toEqual([
            ['confirmed'],
            ['4'],
        ]);
        await fireEvent.change(one('row-role'), { target: { value: '7' } });
        expect(state().rows[1].r).toBe('7');
        await fireEvent.change(one('row-role'), { target: { value: '' } });
        expect(state().rows[1].r).toBeNull();

        // The status belongs to events: without the kind it is no longer offered.
        const offers = () =>
            [...one<HTMLSelectElement>('row-attribute', 1).options].map(
                (option) => option.value,
            );
        expect(offers()).toContain('status');
        await fireEvent.click(
            container.querySelector('[data-test="kind-event"]') as HTMLElement,
        );
        expect(state().kinds).toEqual(['rental', 'blocked_period']);
        expect(offers()).not.toContain('status');
        await fireEvent.click(
            container.querySelector('[data-test="kind-event"]') as HTMLElement,
        );
        expect(state().kinds).toEqual(ALL);
    });
});
