import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import DefinitionView from './DefinitionView.svelte';

const criteria = [
    {
        name: 'title',
        label: 'Title',
        section: 'texts',
        type: 'text',
        operators: ['contains'],
        kinds: ['event'],
        choices: null,
    },
];

const row = (value: string, l = 'and') => ({
    a: 'title',
    o: 'contains',
    l,
    v: [value],
    r: null,
});

describe('DefinitionView @FR-LST-007 @FR-LST-010', () => {
    it('says the kinds and the rows in words, a priority group in a numbered frame', async () => {
        const { container } = render(DefinitionView, {
            props: {
                criteria,
                choices: {},
                kinds: ['event', 'rental'],
                rows: [
                    row('Advent'),
                    row('Vesper', 'prioritised_or'),
                    row('Mass', 'or'),
                ],
            },
        });
        const rows = [
            ...container.querySelectorAll('[data-test="definition-row"]'),
        ].map((line) => (line.textContent ?? '').replace(/\s+/g, ' ').trim());

        expect(container.textContent).toContain('Event, Rental');
        expect(rows).toEqual([
            'Title contains Advent',
            'or (priority group) Title contains Vesper',
            'or Title contains Mass',
        ]);
        const group = container.querySelector('[data-test="priority-group"]');
        expect(group?.textContent).toContain(
            'Priority group 1, evaluated first',
        );
        expect(
            group?.querySelectorAll('[data-test="definition-row"]'),
        ).toHaveLength(2);
        await expectNoAxeViolations(container);
    });

    it('names a problem on its row or on the whole definition, and says when there is no row', () => {
        const { container, rerender } = render(DefinitionView, {
            props: {
                criteria,
                choices: {},
                kinds: ['event'],
                rows: [row('Advent'), row('Vesper')],
                problems: [
                    { row: 1, message: 'Not offered here.' },
                    { row: null, message: 'No kind.' },
                ],
            },
        });
        const problems = [
            ...container.querySelectorAll('[data-test="definition-problem"]'),
        ];

        expect(problems.map((problem) => problem.textContent)).toEqual([
            'No kind.',
            'Not offered here.',
        ]);
        expect(
            container.querySelectorAll('[data-test="definition-row"]')[1]
                .textContent,
        ).toContain('Not offered here.');

        void rerender({
            criteria,
            choices: {},
            kinds: ['event'],
            rows: [],
            problems: [],
        });
    });

    it('says that a definition without a row returns everything of its kinds', () => {
        const { container } = render(DefinitionView, {
            props: { criteria, choices: {}, kinds: ['event'], rows: [] },
        });

        expect(container.querySelectorAll('ol')).toHaveLength(0);
        expect(container.textContent).toContain('No criterion');
    });
});
