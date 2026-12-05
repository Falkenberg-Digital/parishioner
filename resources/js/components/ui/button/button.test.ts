import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './button.fixture.svelte';

describe('button', () => {
    it('renders every variant and size and reacts to clicks', async () => {
        const { container } = render(Fixture);

        await fireEvent.click(screen.getByRole('button', { name: 'Clicked 0' }));
        expect(screen.getByRole('button', { name: 'Clicked 1' })).toBeTruthy();
        expect((screen.getByRole('button', { name: 'Disabled' }) as HTMLButtonElement).disabled).toBe(true);
        expect(screen.getByRole('link', { name: 'As link' })).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
