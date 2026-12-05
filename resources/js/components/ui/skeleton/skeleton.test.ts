import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './skeleton.fixture.svelte';

describe('skeleton', () => {
    it('renders a placeholder block', async () => {
        const { container } = render(Fixture);

        expect(container.querySelector('[data-slot="skeleton"], div')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
