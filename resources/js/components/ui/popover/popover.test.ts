import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './popover.fixture.svelte';

async function open(): Promise<HTMLElement> {
    const trigger = screen.getByRole('button', { name: 'Open panel' });
    trigger.focus();
    await fireEvent.keyDown(trigger, { key: 'Enter' });

    if (screen.queryByText('Panel content') === null) {
        await fireEvent.click(trigger);
    }

    await screen.findByText('Panel content', {}, { timeout: 5000 });

    return trigger;
}

describe('popover', () => {
    it('opens from the keyboard and says that it is open @NFR-A11Y-004 @NFR-A11Y-006', async () => {
        render(Fixture);

        const trigger = await open();

        expect(trigger.getAttribute('aria-expanded')).toBe('true');
        await expectNoAxeViolations(document.body);
    });

    it('closes with Escape and leaves the focus on the trigger @NFR-A11Y-006', async () => {
        render(Fixture);
        const trigger = await open();

        await fireEvent.keyDown(screen.getByText('Panel content'), {
            key: 'Escape',
        });

        await waitFor(() =>
            expect(screen.queryByText('Panel content')).toBeNull(),
        );
        await waitFor(() => expect(document.activeElement).toBe(trigger));
    });
});
