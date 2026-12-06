type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

/** A rental status as the server sends it: its shipped key, if it has one, and its name. */
export type RentalStatus = { key: string | null; name: string };

/**
 * The state of a booking as text and a tone: an event's status, a rental's status by its name (a
 * catalog of the tenant, ADR-0057), or none.
 */
export function bookingState(
    booking: { status: string | null; rentalStatus: RentalStatus | null },
    translate: (key: string) => string,
): { text: string; tone: Tone } | null {
    if (booking.status !== null) {
        const tones: Record<string, Tone> = {
            planned: 'info',
            confirmed: 'success',
            cancelled: 'neutral',
        };

        return {
            text: translate(`bookings.status.${booking.status}`),
            tone: tones[booking.status] ?? 'neutral',
        };
    }
    if (booking.rentalStatus !== null) {
        const tones: Record<string, Tone> = {
            requested: 'info',
            confirmed: 'success',
            released_for_invoicing: 'neutral',
            cancelled: 'neutral',
        };

        return {
            text: booking.rentalStatus.name,
            tone: tones[booking.rentalStatus.key ?? ''] ?? 'info',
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
