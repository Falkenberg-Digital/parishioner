import { page } from '@inertiajs/svelte';
import { render, screen, within } from '@testing-library/svelte';
import { afterEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import TrafficLightBar from './TrafficLightBar.svelte';

const props = page.props as Record<string, unknown>;

describe('TrafficLightBar', () => {
    afterEach(() => {
        delete props.trafficLights;
    });

    it('@FR-LST-071 has no bar for an account without a traffic light', () => {
        const { container } = render(TrafficLightBar);

        expect(container.querySelector('nav')).toBeNull();
        props.trafficLights = [];
        expect(
            render(TrafficLightBar).container.querySelector('nav'),
        ).toBeNull();
    });

    it('@FR-LST-071 @FR-LST-072 @FR-LST-069 shows each light with its label and count as a link to its list', async () => {
        props.trafficLights = [
            {
                list: 7,
                name: 'Open requests',
                available: true,
                count: 2,
                colour: 'amber',
                label: 'A few',
                from: 1,
                until: 3,
                shown: true,
            },
            { list: 9, name: null, available: false },
        ];
        const { container } = render(TrafficLightBar);

        const bar = screen.getByRole('navigation', {
            name: 'Your traffic lights',
        });
        const [light, gone] = within(bar).getAllByRole('link');
        expect(light.getAttribute('href')).toMatch(/\/lists\/7$/);
        expect(light.textContent).toContain('Open requests');
        expect(light.textContent).toContain('A few');
        expect(light.textContent).toContain('Bookings: 2');
        expect(light.textContent).toContain('applies from 1 to 3 bookings');
        expect(
            light
                .querySelector('[data-test="traffic-light"]')
                ?.getAttribute('data-colour'),
        ).toBe('amber');
        // A list the account may no longer see: no colour, no count, and where it can be removed.
        expect(gone.getAttribute('href')).toMatch(/\/lists\/9$/);
        expect(gone.textContent?.trim()).toBe('List unavailable');
        await expectNoAxeViolations(container);
    });
});
