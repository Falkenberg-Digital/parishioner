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

/** What stands against a resource, named by a word and a tone (FR-BKG-036: never colour alone). */
export function obstacleState(type: string): { label: string; tone: Tone } {
    return {
        label: `availability.obstacle.${type}`,
        tone: type === 'soft' || type === 'tight' ? 'warning' : 'danger',
    };
}

/**
 * Whether a resource is available for a booking, as a label key and a tone: a soft conflict or a
 * tight turnaround leaves it available, with warnings (FR-BKG-033 criterion 2).
 */
export function resourceState(resource: {
    available: boolean;
    obstacles: unknown[];
}): { label: string; tone: Tone } {
    if (!resource.available) {
        return { label: 'availability.state.unavailable', tone: 'danger' };
    }

    return resource.obstacles.length > 0
        ? {
              label: 'availability.state.available_with_warnings',
              tone: 'warning',
          }
        : { label: 'availability.state.available', tone: 'success' };
}

/**
 * The address that opens the user's own mail program with a message to the organizer, carrying the
 * booking's title and start (FR-EVT-041 criterion 3). The system sends nothing itself.
 */
export function organizerMessage(
    email: string,
    title: string,
    start: string,
): string {
    return `mailto:${encodeURIComponent(email).replace(/%40/g, '@')}?subject=${encodeURIComponent(title)}&body=${encodeURIComponent(`${title}\n${start}\n\n`)}`;
}
