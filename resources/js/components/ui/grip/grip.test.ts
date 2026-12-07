import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './grip.fixture.svelte';

function order(container: HTMLElement): string[] {
    return [...container.querySelectorAll('[data-test="row"]')].map((row) => (row.textContent ?? '').trim().charAt(0));
}

describe('grip @NFR-A11Y-002', () => {
    it('moves its row with the arrow keys and keeps the focus on the handle', async () => {
        const { container } = render(Fixture);

        await fireEvent.keyDown(screen.getByRole('button', { name: 'Move a' }), { key: 'ArrowDown' });
        expect(order(container)).toEqual(['b', 'a', 'c']);
        await waitFor(() => expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Move a' })));

        await fireEvent.keyDown(screen.getByRole('button', { name: 'Move a' }), { key: 'ArrowDown' });
        await fireEvent.keyDown(screen.getByRole('button', { name: 'Move a' }), { key: 'ArrowDown' });
        expect(order(container)).toEqual(['b', 'c', 'a']);
    });

    it('does not move the first row up or the last row down, and has a name', async () => {
        const { container } = render(Fixture);

        await fireEvent.keyDown(screen.getByRole('button', { name: 'Move a' }), { key: 'ArrowUp' });
        await fireEvent.keyDown(screen.getByRole('button', { name: 'Move c' }), { key: 'ArrowDown' });
        expect(order(container)).toEqual(['a', 'b', 'c']);
        await expectNoAxeViolations(container);
    });
});
