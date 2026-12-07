import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import AuthSimpleLayout from './AuthSimpleLayout.svelte';

// ADR-0091: the sign-in pages draw a large logo with a drop shadow and no description line.
describe('AuthSimpleLayout @FR-USR-004', () => {
    it('draws the logo large, with a drop shadow', () => {
        const { container } = render(AuthSimpleLayout, { title: 'Log in' });
        const logo = container.querySelector('[data-slot="logo"]');
        expect(logo?.getAttribute('class')).toContain('size-40');
        expect(logo?.getAttribute('class')).toContain('drop-shadow-lg');
    });

    it('shows no description line when none is given', () => {
        const { container } = render(AuthSimpleLayout, { title: 'Log in' });
        expect(container.querySelector('p.text-muted-foreground')).toBeNull();
    });
});
