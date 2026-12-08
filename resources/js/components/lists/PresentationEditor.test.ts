import { fireEvent, render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './PresentationEditor.fixture.svelte';

const offered = [
    { name: 'start', label: 'Start', sortable: true },
    { name: 'title', label: 'Title', sortable: true },
    { name: 'rooms', label: 'Rooms', sortable: true },
    { name: 'involved_persons', label: 'Persons involved', sortable: false },
];

const state = (container: HTMLElement) =>
    JSON.parse(
        container.querySelector('[data-test="state"]')?.textContent ?? '{}',
    ) as {
        columns: { a: string; label: string; width: string }[];
        sort: { a: string; d: string }[];
    };

const all = (container: HTMLElement, test: string) => [
    ...container.querySelectorAll<HTMLElement>(`[data-test="${test}"]`),
];

const mount = (more: Record<string, unknown> = {}) =>
    render(Fixture, {
        props: {
            offered,
            initialColumns: [
                { a: 'start', label: '', width: '' },
                { a: 'title', label: '', width: '' },
            ],
            initialSort: [{ a: 'start', d: 'asc' }],
            ...more,
        },
    });

describe('PresentationEditor @FR-LST-012 @FR-LST-014', () => {
    it('adds, changes, moves and removes columns up to the limit @FR-LST-013', async () => {
        const { container } = mount();
        const add = all(container, 'add-column')[0] as HTMLButtonElement;

        await expectNoAxeViolations(container);
        // A new column shows what is not shown yet.
        await fireEvent.click(add);
        expect(state(container).columns.map((column) => column.a)).toEqual([
            'start',
            'title',
            'rooms',
        ]);
        expect(add.disabled).toBe(true);

        await fireEvent.change(all(container, 'column-attribute')[2], {
            target: { value: 'involved_persons' },
        });
        await fireEvent.input(all(container, 'column-label')[2], {
            target: { value: 'Who' },
        });
        await fireEvent.change(all(container, 'column-width')[2], {
            target: { value: 'wide' },
        });
        expect(state(container).columns[2]).toEqual({
            a: 'involved_persons',
            label: 'Who',
            width: 'wide',
        });

        // The arrow keys on the handle move a column; the first cannot go up and the last cannot go down.
        await fireEvent.keyDown(all(container, 'column-grip')[0], {
            key: 'ArrowUp',
        });
        await fireEvent.keyDown(all(container, 'column-grip')[2], {
            key: 'ArrowDown',
        });
        expect(state(container).columns.map((column) => column.a)).toEqual([
            'start',
            'title',
            'involved_persons',
        ]);
        await fireEvent.keyDown(all(container, 'column-grip')[2], {
            key: 'ArrowUp',
        });
        await fireEvent.keyDown(all(container, 'column-grip')[0], {
            key: 'ArrowDown',
        });
        expect(state(container).columns.map((column) => column.a)).toEqual([
            'involved_persons',
            'start',
            'title',
        ]);

        await fireEvent.click(all(container, 'column-remove')[1]);
        expect(state(container).columns.map((column) => column.a)).toEqual([
            'involved_persons',
            'title',
        ]);
        expect(add.disabled).toBe(false);
        expect(all(container, 'column-row')).toHaveLength(2);
    });

    it('orders by up to the limit of attributes that can be sorted by @FR-LST-015', async () => {
        const { container } = mount();
        const add = all(container, 'add-sort')[0] as HTMLButtonElement;
        const options = () =>
            [
                ...all(container, 'sort-attribute')[0].querySelectorAll(
                    'option',
                ),
            ].map((option) => option.value);

        expect(options()).toEqual(['start', 'title', 'rooms']);
        await fireEvent.click(add);
        expect(state(container).sort).toEqual([
            { a: 'start', d: 'asc' },
            { a: 'title', d: 'asc' },
        ]);
        expect(add.disabled).toBe(true);
        await fireEvent.change(all(container, 'sort-attribute')[1], {
            target: { value: 'rooms' },
        });
        await fireEvent.change(all(container, 'sort-direction')[1], {
            target: { value: 'desc' },
        });
        expect(state(container).sort[1]).toEqual({ a: 'rooms', d: 'desc' });
        await fireEvent.click(all(container, 'sort-remove')[0]);
        expect(state(container).sort).toEqual([{ a: 'rooms', d: 'desc' }]);
        expect(add.disabled).toBe(false);
    });

    it('keeps what is no longer offered visible and shows the refusals', () => {
        const { container } = mount({
            initialColumns: [{ a: 'old_column', label: '', width: '' }],
            initialSort: [{ a: 'involved_persons', d: 'asc' }],
            errors: { columns: 'A column is not offered.', sort: 'No order.' },
        });

        expect(
            all(container, 'column-attribute')[0].querySelector('option')
                ?.textContent,
        ).toContain('old_column');
        expect(
            all(container, 'sort-attribute')[0].querySelector('option')
                ?.textContent,
        ).toContain('involved_persons');
        expect(container.textContent).toContain('A column is not offered.');
        expect(container.textContent).toContain('No order.');
    });

    it('offers nothing to add when nothing is offered', () => {
        const { container } = mount({
            offered: [],
            initialColumns: [],
            initialSort: [],
        });

        expect(
            (all(container, 'add-column')[0] as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(
            (all(container, 'add-sort')[0] as HTMLButtonElement).disabled,
        ).toBe(true);
    });

    it('chooses the colour rule in a field of the form and keeps one that is no longer offered @FR-LST-017', async () => {
        const colours = [
            { name: 'status', label: 'Status' },
            { name: 'rooms', label: 'Rooms' },
        ];
        const { container, unmount } = mount({ colours });
        const rule = () =>
            container.querySelector<HTMLSelectElement>(
                '[data-test="colour-rule"]',
            ) as HTMLSelectElement;

        expect(rule().name).toBe('colour');
        expect(rule().value).toBe('default');
        expect(
            [...rule().options].map((option) => [option.value, option.text]),
        ).toEqual([
            ['default', 'List default (booking kind)'],
            ['status', 'Status'],
            ['rooms', 'Rooms'],
        ]);
        unmount();

        const stale = mount({
            colours,
            colour: 'equipment',
            errors: { colour: 'This colour rule is not offered.' },
        });
        const kept = stale.container.querySelector<HTMLSelectElement>(
            '[data-test="colour-rule"]',
        ) as HTMLSelectElement;

        expect(kept.value).toBe('equipment');
        expect(kept.options[1].text).toContain('equipment');
        expect(kept.options).toHaveLength(4);
        expect(stale.container.textContent).toContain(
            'This colour rule is not offered.',
        );
        stale.unmount();

        const chosen = mount({ colours, colour: 'rooms' });

        expect(
            chosen.container.querySelector<HTMLSelectElement>(
                '[data-test="colour-rule"]',
            )?.value,
        ).toBe('rooms');
        expect(
            chosen.container.querySelector<HTMLSelectElement>(
                '[data-test="colour-rule"]',
            )?.options,
        ).toHaveLength(3);
    });
});
