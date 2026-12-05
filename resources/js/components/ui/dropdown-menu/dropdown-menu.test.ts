import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './dropdown-menu.fixture.svelte';

describe('dropdown-menu', () => {
    it('opens and runs an item', async () => {
        const { container } = render(Fixture);

        await fireEvent.click(screen.getByRole('button', { name: 'Open menu' }));
        await fireEvent.click(screen.getByText('Profile'));
        expect(screen.getByText('Chosen: profile')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
