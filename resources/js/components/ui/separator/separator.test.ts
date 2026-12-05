import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './separator.fixture.svelte';

describe('separator', () => {
    it('renders horizontal and vertical separators', async () => {
        const { container } = render(Fixture);

        expect(container.querySelectorAll('.bg-border')).toHaveLength(2);
        expect(container.querySelector('.w-px')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
