import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './tooltip.fixture.svelte';

describe('tooltip', () => {
    it('shows its content when open', async () => {
        const { container } = render(Fixture);

        expect(screen.getAllByText('Tooltip text').length).toBeGreaterThan(0);
        await expectNoAxeViolations(container);
    });
});
