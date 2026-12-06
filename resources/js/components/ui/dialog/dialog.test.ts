import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './dialog.fixture.svelte';

async function open(): Promise<HTMLElement> {
    const trigger = screen.getByRole('button', { name: 'Open dialog' });
    trigger.focus();
    await fireEvent.click(trigger);
    await screen.findByRole('dialog');

    return trigger;
}

describe('dialog', () => {
    it('moves focus inside when it opens and names itself by its title @NFR-A11Y-006', async () => {
        render(Fixture);

        await open();

        const dialog = screen.getByRole('dialog', { name: 'Dialog title' });
        await waitFor(() => expect(dialog.contains(document.activeElement)).toBe(true));
        expect(dialog.getAttribute('aria-describedby')).toBeTruthy();
        expect(screen.getByRole('heading', { level: 2, name: 'Dialog title' })).toBeTruthy();
        await expectNoAxeViolations(document.body);
    });

    it.each(['Done', 'Close'])('closes with the %s button and returns focus to the trigger @NFR-A11Y-006', async (name) => {
        render(Fixture);
        const trigger = await open();

        await fireEvent.click(screen.getByRole('button', { name }));

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });

    it('closes with Escape @NFR-A11Y-004', async () => {
        render(Fixture);
        const trigger = await open();

        await fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });
});
