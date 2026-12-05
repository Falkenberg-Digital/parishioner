import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './navigation-menu.fixture.svelte';

describe('navigation-menu', () => {
    it('renders links in a navigation landmark', async () => {
        const { container } = render(Fixture);

        expect(screen.getByRole('navigation')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Dashboard' }).getAttribute('href')).toBe('/dashboard');
        await expectNoAxeViolations(container);
    });
});
