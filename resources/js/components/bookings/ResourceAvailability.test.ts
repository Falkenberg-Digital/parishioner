import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import ResourceAvailability from './ResourceAvailability.svelte';

describe('ResourceAvailability @FR-BKG-033 @FR-BKG-036', () => {
    it('states that a free room is available and names its buffer rule', () => {
        const { container } = render(ResourceAvailability, {
            props: {
                resource: {
                    kind: 'room',
                    id: 3,
                    code: 'STM-SAAL',
                    name: 'Saal',
                    bufferBefore: 1,
                    bufferAfter: 2,
                    available: true,
                    obstacles: [],
                },
            },
        });

        expect(container.querySelector('#room-3')).not.toBeNull();
        expect(screen.getByText('Available')).toBeTruthy();
        expect(
            screen.getByText(
                'Buffer rule: 1 days free before and 2 days after each booking.',
            ),
        ).toBeTruthy();
        expect(screen.queryByText('Open in the resource catalog')).toBeNull();
    });

    it('names a conflict and a tight turnaround in words and links to the other booking', async () => {
        const { container } = render(ResourceAvailability, {
            props: {
                mayMaintain: true,
                resource: {
                    kind: 'room',
                    id: 3,
                    code: 'STM-SAAL',
                    name: 'Saal',
                    bufferBefore: 0,
                    bufferAfter: 0,
                    available: false,
                    obstacles: [
                        {
                            type: 'taken',
                            text: 'Booked by “Probe”.',
                            booking: 7,
                            title: 'Probe',
                        },
                        {
                            type: 'tight',
                            text: '“Basar” is closer.',
                            booking: 9,
                            title: 'Basar',
                        },
                    ],
                },
            },
        });

        expect(screen.getByText('Not available')).toBeTruthy();
        expect(screen.getByText('Conflict')).toBeTruthy();
        expect(screen.getByText('Tight turnaround')).toBeTruthy();
        expect(screen.getByText('Booked by “Probe”.')).toBeTruthy();
        expect(screen.getByText('No buffer rule.')).toBeTruthy();
        expect(
            screen.getAllByRole('link').map((link) => {
                const url = new URL(
                    link.getAttribute('href') ?? '',
                    'http://x',
                );

                return [url.pathname + url.hash, link.textContent?.trim()];
            }),
        ).toEqual([
            ['/bookings/7', 'Open “Probe”'],
            ['/bookings/9', 'Open “Basar”'],
            ['/resources#room-3', 'Open in the resource catalog'],
        ]);
        await expectNoAxeViolations(container);
    });

    it('shows a piece of equipment without a buffer rule, available with a warning', () => {
        const { container } = render(ResourceAvailability, {
            props: {
                resource: {
                    kind: 'equipment',
                    id: 5,
                    name: 'Beamer',
                    available: true,
                    obstacles: [
                        {
                            type: 'soft',
                            text: 'Also used by “Probe”.',
                            booking: 7,
                            title: 'Probe',
                        },
                    ],
                },
            },
        });

        expect(container.querySelector('#equipment-5')).not.toBeNull();
        expect(screen.getByText('Available, with warnings')).toBeTruthy();
        expect(screen.getByText('Soft conflict')).toBeTruthy();
        expect(
            container.querySelector('[data-test="availability-buffer"]'),
        ).toBeNull();
    });
});
