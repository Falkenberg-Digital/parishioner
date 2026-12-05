import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './icon.fixture.svelte';

describe('icon', () => {
    it('renders the icons as SVG', async () => {
        const { container } = render(Fixture);

        expect(container.querySelectorAll('svg')).toHaveLength(2);
        await expectNoAxeViolations(container);
    });
});
