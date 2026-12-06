import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './segmented-control.fixture.svelte';

describe('segmented control @NFR-A11Y-006', () => {
    it('names the group, says which choice is pressed and changes it on click', async () => {
        const { container } = render(Fixture);

        expect(screen.getByRole('group', { name: 'Catalog' })).toBeTruthy();
        const roles = screen.getByRole('button', { name: 'Roles' });
        const services = screen.getByRole('button', { name: 'Services' });
        expect([roles.getAttribute('aria-pressed'), services.getAttribute('aria-pressed')]).toEqual(['true', 'false']);

        await fireEvent.click(services);

        expect([roles.getAttribute('aria-pressed'), services.getAttribute('aria-pressed')]).toEqual(['false', 'true']);
        expect(screen.getByText('Chosen: services')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
