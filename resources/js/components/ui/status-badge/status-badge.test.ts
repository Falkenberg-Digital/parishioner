import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './status-badge.fixture.svelte';
import Swatches from './swatches.fixture.svelte';

describe('status-badge', () => {
    it('always shows its label, never colour alone @NFR-A11Y-002', async () => {
        const { container } = render(Fixture);

        for (const tone of ['neutral', 'info', 'success', 'warning', 'danger', 'default tone']) {
            expect(screen.getByText(tone)).toBeTruthy();
        }
        expect(container.querySelector('.bg-status-danger')).toBeTruthy();
        await expectNoAxeViolations(container);
    });

    it('chooses one colour from swatches that carry their names @NFR-A11Y-002', async () => {
        const { container } = render(Swatches);

        expect(screen.getByRole('radiogroup', { name: 'Colour' })).toBeTruthy();
        expect((screen.getByRole('radio', { name: 'Amber' }) as HTMLInputElement).checked).toBe(true);
        await fireEvent.click(screen.getByRole('radio', { name: 'Red' }));

        await waitFor(() => expect(screen.getByText('Chosen: red')).toBeTruthy());
        expect((screen.getByRole('radio', { name: 'Amber' }) as HTMLInputElement).checked).toBe(false);
        expect(screen.getByRole('radio', { name: 'No colour' })).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
