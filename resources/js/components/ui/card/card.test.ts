import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './card.fixture.svelte';

describe('card', () => {
    it('renders all parts', async () => {
        const { container } = render(Fixture);

        for (const text of ['Title', 'Description', 'Action', 'Content', 'Footer']) {
            expect(screen.getByText(text)).toBeTruthy();
        }
        await expectNoAxeViolations(container);
    });
});
