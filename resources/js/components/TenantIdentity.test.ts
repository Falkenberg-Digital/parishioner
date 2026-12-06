import { page } from '@inertiajs/svelte';
import { render, screen } from '@testing-library/svelte';
import { afterEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import TenantIdentity from './TenantIdentity.svelte';

const props = page.props as Record<string, unknown>;

describe('TenantIdentity @NFR-TEN-012', () => {
    afterEach(() => {
        delete props.tenant;
    });

    it('names the tenant and every parish', async () => {
        props.tenant = {
            name: 'Pastoralraum Baden',
            allParishes: true,
            parishes: [],
        };
        const { container } = render(TenantIdentity);

        const region = screen.getByRole('region', { name: 'Where you work' });
        expect(region.textContent).toContain('Pastoralraum Baden');
        expect(region.textContent).toContain('All parishes');
        await expectNoAxeViolations(container);
    });

    it('lists the parishes in reach and leaves out the line without any', () => {
        props.tenant = {
            name: 'Pastoralraum Baden',
            allParishes: false,
            parishes: ['Wettingen', 'Baden'],
        };
        const { unmount } = render(TenantIdentity);

        expect(screen.getByText('Wettingen and Baden')).toBeTruthy();
        unmount();
        props.tenant = {
            name: 'Pastoralraum Baden',
            allParishes: false,
            parishes: [],
        };
        render(TenantIdentity);
        expect(screen.getByRole('region').querySelectorAll('p')).toHaveLength(
            1,
        );
    });

    it('shows nothing outside a tenant', () => {
        props.tenant = null;
        const { container } = render(TenantIdentity);

        expect(container.textContent?.trim()).toBe('');
    });
});
