import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './sidebar.fixture.svelte';

describe('sidebar', () => {
    it('collapses with its trigger and keyboard shortcut', async () => {
        const { container } = render(Fixture);

        const sidebar = container.querySelector('[data-state]');
        expect(sidebar?.getAttribute('data-state')).toBe('expanded');
        await fireEvent.click(screen.getByRole('button', { name: 'Toggle sidebar' }));
        expect(container.querySelector('[data-state]')?.getAttribute('data-state')).toBe('collapsed');
        await fireEvent.keyDown(window, { key: 'b', ctrlKey: true });
        expect(container.querySelector('[data-state]')?.getAttribute('data-state')).toBe('expanded');
        await expectNoAxeViolations(container);
    });

    it('keeps the name of a collapsed item on the control itself, not only in its tooltip @NFR-A11Y-003', async () => {
        render(Fixture);

        await fireEvent.click(screen.getByRole('button', { name: 'Toggle sidebar' }));

        expect(screen.getByRole('button', { name: 'Dashboard' })).toBeTruthy();
        expect(screen.queryByRole('tooltip')).toBeNull();
        // The state lives in a cookie; leave it expanded for the other test.
        await fireEvent.click(screen.getByRole('button', { name: 'Toggle sidebar' }));
    });
});
