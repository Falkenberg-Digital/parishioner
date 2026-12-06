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
