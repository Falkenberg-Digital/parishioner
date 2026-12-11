import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import RankedBars from './RankedBars.svelte';

const widths = (container: Element) =>
    Array.from(
        container.querySelectorAll<HTMLElement>('.bg-chart-1'),
        (bar) => bar.style.width,
    );

describe('RankedBars', () => {
    it('measures every bar against the largest', async () => {
        const { container } = render(RankedBars, {
            rows: [
                { name: 'Hall', value: 8, note: 'last month: 6' },
                { name: 'Chapel', value: 2 },
            ],
        });

        expect(widths(container)).toEqual(['100%', '25%']);
        expect(container.textContent).toContain('last month: 6');
        await expectNoAxeViolations(container);
    });

    it('draws no bar for nothing', () => {
        const { container } = render(RankedBars, {
            rows: [{ name: 'Monday', value: 0 }],
        });

        expect(widths(container)).toEqual(['0%']);
    });
});
