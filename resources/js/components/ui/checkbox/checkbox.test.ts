import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './checkbox.fixture.svelte';

describe('checkbox', () => {
    it('toggles when clicked', async () => {
        const { container } = render(Fixture);

        const [box] = screen.getAllByRole('checkbox');
        await fireEvent.click(box);
        expect(screen.getByText(/Accept yes/)).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
