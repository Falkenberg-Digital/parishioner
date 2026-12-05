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
});
