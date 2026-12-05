import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './alert.fixture.svelte';

describe('alert', () => {
    it('renders both variants as alerts', async () => {
        const { container } = render(Fixture);

        expect(screen.getAllByRole('alert')).toHaveLength(2);
        expect(screen.getByText('Destructive alert')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
