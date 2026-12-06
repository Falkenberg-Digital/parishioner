import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import BookingFilter from './BookingFilter.svelte';

const criteria = [
    {
        name: 'booking_kind',
        kinds: ['event', 'rental', 'blocked_period'],
        options: [
            { value: 'event', label: 'Event' },
            { value: 'rental', label: 'Rental' },
        ],
    },
    {
        name: 'status',
        kinds: ['event'],
        options: [{ value: 'planned', label: 'Planned' }],
    },
    {
        name: 'equipment',
        kinds: ['event', 'rental', 'blocked_period'],
        options: [],
    },
];

describe('BookingFilter @FR-BKG-032', () => {
    it('states the applicable kinds of every criterion and hides one without values', async () => {
        const { container } = render(BookingFilter, {
            props: { criteria, filter: {}, onapply: vi.fn() },
        });

        expect(
            screen.getByText('Applies to: Event, Rental, Blocked period'),
        ).toBeTruthy();
        expect(screen.getByText('Applies to: Event')).toBeTruthy();
        expect(
            container.querySelector('[data-test="criterion-equipment"]'),
        ).toBeNull();
        expect(container.querySelector('details')?.open).toBe(false);
        expect(screen.queryByText('Clear filter')).toBeNull();
        await expectNoAxeViolations(container);
    });

    it('hands the chosen values to the list and clears them', async () => {
        const onapply = vi.fn();
        const { container } = render(BookingFilter, {
            props: { criteria, filter: { booking_kind: ['rental'] }, onapply },
        });

        expect(container.querySelector('details')?.open).toBe(true);
        expect(
            (screen.getByLabelText('Rental') as HTMLInputElement).checked,
        ).toBe(true);
        await fireEvent.click(screen.getByLabelText('Planned'));
        await fireEvent.submit(
            container.querySelector('form') as HTMLFormElement,
        );
        expect(onapply).toHaveBeenLastCalledWith({
            booking_kind: ['rental'],
            status: ['planned'],
        });

        await fireEvent.click(screen.getByText('Clear filter'));
        expect(onapply).toHaveBeenLastCalledWith({});
    });

    it('explains a refused filter with the kinds the criterion applies to', () => {
        render(BookingFilter, {
            props: {
                criteria,
                filter: { booking_kind: ['rental'], status: ['planned'] },
                refusal: { criterion: 'status', kinds: ['event'] },
                onapply: vi.fn(),
            },
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'The criterion "Event status" applies only to: Event.',
        );
    });
});
