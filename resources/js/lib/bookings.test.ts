import { describe, expect, it } from 'vitest';
import {
    approvalState,
    bookingState,
    obstacleState,
    organizerMessage,
    resourceState,
} from './bookings';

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

describe('availability states @FR-BKG-036 @FR-BKG-033', () => {
    it('names every obstacle by a word, with a tone that is not the only sign', () => {
        expect(obstacleState('taken')).toEqual({
            label: 'availability.obstacle.taken',
            tone: 'danger',
        });
        expect(obstacleState('coupled')).toEqual({
            label: 'availability.obstacle.coupled',
            tone: 'danger',
        });
        expect(obstacleState('soft')).toEqual({
            label: 'availability.obstacle.soft',
            tone: 'warning',
        });
        expect(obstacleState('tight')).toEqual({
            label: 'availability.obstacle.tight',
            tone: 'warning',
        });
    });

    it('states whether a resource is available, and that warnings leave it available', () => {
        expect(resourceState({ available: true, obstacles: [] })).toEqual({
            label: 'availability.state.available',
            tone: 'success',
        });
        expect(
            resourceState({ available: true, obstacles: [{ type: 'tight' }] }),
        ).toEqual({
            label: 'availability.state.available_with_warnings',
            tone: 'warning',
        });
        expect(
            resourceState({ available: false, obstacles: [{ type: 'taken' }] }),
        ).toEqual({ label: 'availability.state.unavailable', tone: 'danger' });
    });
});

describe('organizerMessage @FR-EVT-041', () => {
    it('addresses the organizer and carries the title and the start', () => {
        expect(
            organizerMessage(
                'anna.muster@example.ch',
                'Advent & Konzert?',
                '20.12.2026, 17:00',
            ),
        ).toBe(
            'mailto:anna.muster@example.ch?subject=Advent%20%26%20Konzert%3F&body=Advent%20%26%20Konzert%3F%0A20.12.2026%2C%2017%3A00%0A%0A',
        );
    });

    it('lets no address or title add a recipient or a header', () => {
        const address = organizerMessage(
            'a@example.ch?cc=b@example.ch',
            'x&bcc=c@example.ch',
            '',
        );

        expect(address.split('?')).toHaveLength(2);
        expect(address).not.toContain('&bcc=');
        expect(address).not.toContain('?cc=');
    });
});
