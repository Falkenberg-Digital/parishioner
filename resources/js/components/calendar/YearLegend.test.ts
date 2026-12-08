import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import YearLegend from './YearLegend.svelte';

function legend(more: Record<string, unknown> = {}) {
    return render(YearLegend, {
        props: {
            heat: false,
            threshold: 3,
            days: ['public_holiday'],
            dayColours: { public_holiday: 4 },
            absenceTypes: ['Ferien'],
            colours: [{ token: 1, label: 'Event' }],
            ...more,
        },
    }).container;
}

const items = (container: HTMLElement, name: string) => [
    ...container.querySelectorAll(`[data-test="${name}"]`),
];

describe('YearLegend', () => {
    it('@FR-CAL-019 names each colour and mark in use as text', async () => {
        const container = legend();
        expect(items(container, 'legend-colour')[0].textContent).toContain(
            'Event',
        );
        expect(
            items(container, 'legend-colour')[0]
                .querySelector('[data-slot="value-marker"]')
                ?.getAttribute('data-token'),
        ).toBe('1');
        expect(items(container, 'legend-day')[0].textContent).toContain(
            'Public holidays',
        );
        expect(
            items(container, 'legend-day')[0]
                .querySelector('[data-slot="value-marker"]')
                ?.getAttribute('data-token'),
        ).toBe('4');
        expect(items(container, 'legend-absence')[0].textContent).toBe(
            'Absent: Ferien',
        );
        expect(items(container, 'legend-weekend')).toHaveLength(1);
        expect(container.querySelector('h2')?.textContent).toBe('Legend');
        await expectNoAxeViolations(container);
    });

    it('@FR-CAL-019 leaves out what is switched off and names the heat map in its mode', () => {
        const container = legend({
            heat: true,
            days: [],
            absenceTypes: [],
            colours: [],
        });
        expect(items(container, 'legend-day')).toHaveLength(0);
        expect(items(container, 'legend-absence')).toHaveLength(0);
        expect(items(container, 'legend-colour')).toHaveLength(0);
        expect(items(container, 'legend-weekend')).toHaveLength(0);
        expect(items(container, 'legend-heat')).toHaveLength(1);
        expect(container.textContent).toContain('3');
    });
});
