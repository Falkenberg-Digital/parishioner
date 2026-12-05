import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './select.fixture.svelte';

describe('select', () => {
    it('shows the selected value on its trigger', async () => {
        const { container } = render(Fixture);

        expect(screen.getByRole('combobox', { name: 'Choose a number' }).textContent).toContain('one');
        await expectNoAxeViolations(container);
    });
});
