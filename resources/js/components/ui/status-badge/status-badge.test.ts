import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './status-badge.fixture.svelte';

describe('status-badge', () => {
    it('always shows its label, never colour alone @NFR-A11Y-002', async () => {
        const { container } = render(Fixture);

        for (const tone of ['neutral', 'info', 'success', 'warning', 'danger', 'default tone']) {
            expect(screen.getByText(tone)).toBeTruthy();
        }
        expect(container.querySelector('.bg-status-danger')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
