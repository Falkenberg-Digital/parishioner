import { describe, expect, it } from 'vitest';
import { approvalState, bookingState } from './bookings';

describe('bookingState @FR-EVT-009', () => {
    it('names the status of an event as text with a tone', () => {
        expect(bookingState({ status: 'planned', rentalStatus: null })).toEqual(
            {
                label: 'bookings.status.planned',
                tone: 'info',
            },
        );
        expect(
            bookingState({ status: 'confirmed', rentalStatus: null }),
        ).toEqual({
            label: 'bookings.status.confirmed',
            tone: 'success',
        });
        expect(
            bookingState({ status: 'cancelled', rentalStatus: null }),
        ).toEqual({
            label: 'bookings.status.cancelled',
            tone: 'neutral',
        });
        expect(
            bookingState({ status: 'other', rentalStatus: null })?.tone,
        ).toBe('neutral');
    });

    it('names the status of a rental, and nothing for a blocked period', () => {
        expect(
            bookingState({ status: null, rentalStatus: 'requested' }),
        ).toEqual({
            label: 'bookings.rental_status.requested',
            tone: 'info',
        });
        expect(
            bookingState({ status: null, rentalStatus: 'confirmed' })?.tone,
        ).toBe('success');
        expect(
            bookingState({
                status: null,
                rentalStatus: 'released_for_invoicing',
            })?.tone,
        ).toBe('neutral');
        expect(
            bookingState({ status: null, rentalStatus: 'other' })?.tone,
        ).toBe('neutral');
        expect(bookingState({ status: null, rentalStatus: null })).toBeNull();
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
