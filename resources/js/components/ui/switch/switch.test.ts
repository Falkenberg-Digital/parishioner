import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './switch.fixture.svelte';

describe('switch @NFR-A11Y-006', () => {
    it('announces its state and flips when clicked, from its label too', async () => {
        const { container } = render(Fixture);

        const [toggle] = screen.getAllByRole('switch');
        expect(toggle.getAttribute('aria-checked')).toBe('false');
        await fireEvent.click(toggle);
        expect(toggle.getAttribute('aria-checked')).toBe('true');
        expect(screen.getByText(/Show deactivated on/)).toBeTruthy();
        await fireEvent.click(screen.getByText(/Show deactivated on/));
        expect(toggle.getAttribute('aria-checked')).toBe('false');
        await expectNoAxeViolations(container);
    });

    it('does not change when disabled', async () => {
        render(Fixture);

        const locked = screen.getByRole('switch', { name: 'Locked' });
        await fireEvent.click(locked);

        expect(locked.getAttribute('aria-checked')).toBe('true');
        expect((locked as HTMLButtonElement).disabled).toBe(true);
    });
});
