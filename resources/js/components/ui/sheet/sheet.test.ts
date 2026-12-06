import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './sheet.fixture.svelte';

describe('sheet', () => {
    it.each(['left', 'right', 'top', 'bottom'] as const)(
        'opens from the %s with focus inside and returns it on close @NFR-A11Y-006',
        async (side) => {
            render(Fixture, { props: { side } });
            const trigger = screen.getByRole('button', { name: 'Open sheet' });
            trigger.focus();

            await fireEvent.click(trigger);

            const sheet = await screen.findByRole('dialog', { name: 'Sheet title' });
            await waitFor(() => expect(sheet.contains(document.activeElement)).toBe(true));
            await expectNoAxeViolations(document.body);
            await fireEvent.click(screen.getByRole('button', { name: 'Done' }));
            await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
            await waitFor(() => expect(document.activeElement).toBe(trigger));
        },
    );
});
