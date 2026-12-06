import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './dropdown-menu.fixture.svelte';

async function open(): Promise<HTMLElement> {
    const trigger = screen.getByRole('button', { name: 'Open menu' });
    trigger.focus();
    await fireEvent.keyDown(trigger, { key: 'Enter' });
    await screen.findByRole('menuitem', { name: 'Profile' }, { timeout: 5000 });

    return trigger;
}

describe('dropdown-menu', () => {
    it('opens from the keyboard with focus on its first item @NFR-A11Y-004 @NFR-A11Y-006', async () => {
        render(Fixture);

        const trigger = await open();

        const item = screen.getByRole('menuitem', { name: 'Profile' });
        expect(trigger.getAttribute('aria-expanded')).toBe('true');
        await waitFor(() => expect(document.activeElement).toBe(item));
        await expectNoAxeViolations(document.body);
    });

    it('runs an item and returns focus to the trigger @NFR-A11Y-006', async () => {
        render(Fixture);
        const trigger = await open();

        await fireEvent.keyDown(screen.getByRole('menuitem', { name: 'Profile' }), { key: 'Enter' });

        await waitFor(() => expect(screen.getByText('Chosen: profile')).toBeTruthy());
        await waitFor(() => expect(screen.queryByRole('menu')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('closes with Escape and leaves the state behind it unchanged @NFR-A11Y-006', async () => {
        render(Fixture);
        const trigger = await open();

        await fireEvent.keyDown(screen.getByRole('menu'), { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('menu')).toBeNull());
        expect(screen.getByText('Chosen:')).toBeTruthy();
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('renders an item as the given element', async () => {
        render(Fixture);
        await open();

        const link = screen.getByRole('menuitem', { name: 'Somewhere' });

        expect(link.tagName).toBe('A');
        expect(link.getAttribute('href')).toBe('#somewhere');
        expect(link.className).toContain('rounded-sm');
    });

    it('marks the chosen radio item and changes it', async () => {
        render(Fixture);
        await open();

        expect(screen.getByRole('group', { name: 'Language' })).toBeTruthy();
        expect(screen.getByRole('menuitemradio', { name: 'English' }).getAttribute('aria-checked')).toBe('true');
        await fireEvent.keyDown(screen.getByRole('menuitemradio', { name: 'Deutsch' }), { key: 'Enter' });

        await waitFor(() => expect(screen.getByText('Language: de')).toBeTruthy());
    });
});
