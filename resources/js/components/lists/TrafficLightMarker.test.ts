import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import TrafficLightMarker from './TrafficLightMarker.svelte';

const state = { count: 5, label: 'Many', from: 4, until: null, shown: true };

describe('TrafficLightMarker', () => {
    it('@FR-LST-068 @FR-LST-069 marks a coloured condition with its label and reads a hidden one without a colour', () => {
        const red = render(TrafficLightMarker, {
            props: { state: { ...state, colour: 'red' } },
        }).container;
        expect(
            red.querySelector('[data-slot="status-badge"]')?.textContent,
        ).toContain('Many');
        expect(red.textContent).toContain('Bookings: 5');
        expect(red.textContent).toContain('applies from 4 bookings');

        const hidden = render(TrafficLightMarker, {
            props: { state: { ...state, colour: 'hidden' } },
        }).container;
        expect(hidden.querySelector('[data-slot="status-badge"]')).toBeNull();
        expect(hidden.textContent).toContain('Many');
        expect(hidden.textContent).toContain('Bookings: 5');
    });
});
