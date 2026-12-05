import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './breadcrumb.fixture.svelte';

describe('breadcrumb', () => {
    it('marks the current page', async () => {
        const { container } = render(Fixture);

        expect(screen.getByRole('navigation')).toBeTruthy();
        expect(screen.getByText('Current').getAttribute('aria-current')).toBe('page');
        expect(screen.getByRole('link', { name: 'Section' }).getAttribute('href')).toBe('/section');
        await expectNoAxeViolations(container);
    });
});
