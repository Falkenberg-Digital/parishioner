import { page } from '@inertiajs/svelte';
import { render, screen } from '@testing-library/svelte';
import { afterEach, describe, expect, it } from 'vitest';
import AuthLayout from './AuthLayout.svelte';

const props = page.props as Record<string, unknown>;

// ADR-0091: the sign-in heading names the tenant of the host.
describe('AuthLayout @FR-USR-004', () => {
    afterEach(() => {
        delete props.tenantName;
    });

    it('names the tenant of the host in the heading', () => {
        props.tenantName = 'Pfarrei Wettingen';
        render(AuthLayout, {
            title: 'signin.title',
            tenantTitle: 'signin.title_tenant',
        });
        expect(
            screen.getByRole('heading', {
                name: 'Log in to Pfarrei Wettingen',
            }),
        ).toBeTruthy();
    });

    it('keeps the plain heading where no tenant is known', () => {
        props.tenantName = null;
        render(AuthLayout, {
            title: 'signin.title',
            tenantTitle: 'signin.title_tenant',
        });
        expect(
            screen.getByRole('heading', { name: 'Log in to your account' }),
        ).toBeTruthy();
    });

    it('keeps the plain heading on a page without a tenant title', () => {
        props.tenantName = 'Pfarrei Wettingen';
        render(AuthLayout, { title: 'signin.title' });
        expect(
            screen.getByRole('heading', { name: 'Log in to your account' }),
        ).toBeTruthy();
    });
});
