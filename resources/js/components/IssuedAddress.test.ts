import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import IssuedAddress from './IssuedAddress.svelte';

const props = page.props as Record<string, unknown>;

describe('IssuedAddress', () => {
    beforeEach(() => {
        props.formatting = {
            locale: 'en-GB',
            timeZone: 'Europe/Zurich',
            dateOrder: 'dmy',
            weekStart: 1,
        };
    });

    afterEach(() => {
        delete props.formatting;
    });

    it('@FR-LST-076 @FR-USR-024 shows a newly issued address once, with the day up to which it works', async () => {
        const { container } = render(IssuedAddress, {
            props: {
                title: 'New address',
                issued: {
                    url: 'https://parish.example/personal/pt_abc',
                    expiresAt: Date.UTC(2027, 2, 10, 9, 0) / 1000,
                },
            },
        });

        const box = container.querySelector('[data-test="issued-address"]')!;
        expect(box.getAttribute('role')).toBe('status');
        expect(box.textContent).toContain('New address');
        expect(
            container.querySelector('[data-test="issued-url"]')?.textContent,
        ).toBe('https://parish.example/personal/pt_abc');
        expect(box.textContent).toContain('shown only this once');
        expect(box.textContent).toMatch(/2027/);
        await expectNoAxeViolations(container);
    });
});
