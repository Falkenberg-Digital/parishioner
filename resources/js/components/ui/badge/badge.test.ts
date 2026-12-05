import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './badge.fixture.svelte';

describe('badge', () => {
    it('renders every variant and a link badge', async () => {
        const { container } = render(Fixture);

        expect(screen.getByText('outline')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
