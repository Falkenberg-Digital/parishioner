import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './value-marker.fixture.svelte';

describe('value-marker', () => {
    it('always shows the label of the value beside its colour @NFR-A11Y-002 @FR-LST-017', async () => {
        const { container } = render(Fixture);

        for (const token of [0, 1, 2, 3, 4, 5, 6, 7, 8]) {
            expect(screen.getByText(`value ${token}`)).toBeTruthy();
        }

        expect(container.querySelectorAll('.bg-value-none')).toHaveLength(3);
        expect(container.querySelectorAll('.bg-value-8')).toHaveLength(1);
        expect(screen.getByText('no token').classList.contains('extra')).toBe(true);
        expect(screen.getByText('beyond').dataset.token).toBe('99');
        await expectNoAxeViolations(container);
    });
});
