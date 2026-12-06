import { describe, expect, it } from 'vitest';
import { approvalState, bookingState } from './bookings';

describe('bookingState @FR-EVT-009', () => {
    const translate = (key: string) => `[${key}]`;

    it('names the status of an event as text with a tone', () => {
        expect(
            bookingState({ status: 'planned', rentalStatus: null }, translate),
        ).toEqual({ text: '[bookings.status.planned]', tone: 'info' });
        expect(
            bookingState(
                { status: 'confirmed', rentalStatus: null },
                translate,
            ),
        ).toEqual({ text: '[bookings.status.confirmed]', tone: 'success' });
        expect(
            bookingState(
                { status: 'cancelled', rentalStatus: null },
                translate,
            ),
        ).toEqual({ text: '[bookings.status.cancelled]', tone: 'neutral' });
        expect(
            bookingState({ status: 'other', rentalStatus: null }, translate)
                ?.tone,
        ).toBe('neutral');
    });

    it('names the status of a rental by its name, and nothing for a blocked period @FR-BKG-029', () => {
        const rental = (key: string | null, name: string) =>
            bookingState(
                { status: null, rentalStatus: { key, name } },
                translate,
            );

        expect(rental('requested', 'Angefragt')).toEqual({
            text: 'Angefragt',
            tone: 'info',
        });
        expect(rental('confirmed', 'Zugesagt')?.tone).toBe('success');
        expect(rental('released_for_invoicing', 'Freigegeben')?.tone).toBe(
            'neutral',
        );
        expect(rental('cancelled', 'Abgesagt')?.tone).toBe('neutral');
        expect(rental(null, 'Reserviert')).toEqual({
            text: 'Reserviert',
            tone: 'info',
        });
        expect(
            bookingState({ status: null, rentalStatus: null }, translate),
        ).toBeNull();
    });
});

describe('approvalState @FR-BKG-020', () => {
    it('names each of the five states as text with a tone', () => {
        expect(
            [
                'approved',
                'approved_with_conflict',
                'approved_with_tight_turnaround',
                'not_approved',
                'not_required',
                'unknown',
            ].map(approvalState),
        ).toEqual([
            { label: 'bookings.approval.state.approved', tone: 'success' },
            {
                label: 'bookings.approval.state.approved_with_conflict',
                tone: 'warning',
            },
            {
                label: 'bookings.approval.state.approved_with_tight_turnaround',
                tone: 'warning',
            },
            { label: 'bookings.approval.state.not_approved', tone: 'info' },
            { label: 'bookings.approval.state.not_required', tone: 'neutral' },
            { label: 'bookings.approval.state.unknown', tone: 'neutral' },
        ]);
    });
});
