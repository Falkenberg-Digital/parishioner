import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './spinner.fixture.svelte';

describe('spinner', () => {
    it('renders an animated icon', async () => {
        const { container } = render(Fixture);

        expect(container.querySelectorAll('svg.animate-spin')).toHaveLength(2);
        await expectNoAxeViolations(container);
    });
});
