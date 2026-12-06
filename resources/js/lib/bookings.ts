type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

/** The state of a booking as a label key and a tone: an event's status, a rental's status, or none. */
export function bookingState(booking: {
    status: string | null;
    rentalStatus: string | null;
}): { label: string; tone: Tone } | null {
    if (booking.status !== null) {
        const tones: Record<string, Tone> = {
            planned: 'info',
            confirmed: 'success',
            cancelled: 'neutral',
        };

        return {
            label: `bookings.status.${booking.status}`,
            tone: tones[booking.status] ?? 'neutral',
        };
    }
    if (booking.rentalStatus !== null) {
        const tones: Record<string, Tone> = {
            requested: 'info',
            confirmed: 'success',
            released_for_invoicing: 'neutral',
        };

        return {
            label: `bookings.rental_status.${booking.rentalStatus}`,
            tone: tones[booking.rentalStatus] ?? 'neutral',
        };
    }

    return null;
}

/** An approval state as a label key and a tone (FR-BKG-020 criterion 4: always shown as text). */
export function approvalState(state: string): { label: string; tone: Tone } {
    const tones: Record<string, Tone> = {
        approved: 'success',
        approved_with_conflict: 'warning',
        approved_with_tight_turnaround: 'warning',
        not_approved: 'info',
        not_required: 'neutral',
    };

    return {
        label: `bookings.approval.state.${state}`,
        tone: tones[state] ?? 'neutral',
    };
}
