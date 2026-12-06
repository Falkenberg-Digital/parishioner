import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './reorder-list.fixture.svelte';

describe('ReorderList @NFR-A11Y-006', () => {
    it('gives every row a labelled handle and passes the axe check', async () => {
        const { container } = render(Fixture, { props: { onmove: vi.fn() } });

        const handles = screen.getAllByRole('button');
        expect(handles.map((h) => h.getAttribute('aria-label'))).toEqual([
            'Reorder Organist: drag, or press arrow up or down',
            'Reorder Altar server: drag, or press arrow up or down',
            'Reorder Childcare person: drag, or press arrow up or down',
        ]);
        await expectNoAxeViolations(container);
    });

    it('moves a row one place with the arrow keys on its handle', async () => {
        const onmove = vi.fn().mockResolvedValue(undefined);
        render(Fixture, { props: { onmove } });

        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Altar server/ }),
            {
                key: 'ArrowDown',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Childcare person/ }),
            {
                key: 'ArrowUp',
            },
        );

        expect(
            onmove.mock.calls.map(([item, steps]) => [item.name, steps]),
        ).toEqual([
            ['Altar server', 1],
            ['Childcare person', -1],
        ]);
    });

    it('does not move the first row up or the last row down', async () => {
        const onmove = vi.fn().mockResolvedValue(undefined);
        render(Fixture, { props: { onmove } });

        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Organist/ }),
            {
                key: 'ArrowUp',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Childcare person/ }),
            {
                key: 'ArrowDown',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Organist/ }),
            {
                key: 'Enter',
            },
        );

        expect(onmove).not.toHaveBeenCalled();
    });
});
