/**
 * When the signed-in session ends (ADR-0033 item 4, NFR-A11Y-014), as every page receives it: the
 * server's time and the two deadlines, all in Unix seconds.
 */
export type SessionDeadlines = {
    now: number;
    idleEndsAt: number;
    lifetimeEndsAt: number;
};

export type SessionWarning = {
    /** Whether the warning is due: the session ends within WARNING_SECONDS. */
    due: boolean;
    /** Seconds until the session ends, never below zero. */
    remaining: number;
    /** Whether a request extends the session: true when idleness ends it first. */
    extendable: boolean;
};

export const WARNING_SECONDS = 300;

/** The warning for a session at the server time `serverNow`, or null when nobody is signed in. */
export function sessionWarning(
    deadlines: SessionDeadlines | null,
    serverNow: number,
): SessionWarning | null {
    if (deadlines === null) {
        return null;
    }

    const end = Math.min(deadlines.idleEndsAt, deadlines.lifetimeEndsAt);
    const remaining = Math.max(0, Math.floor(end - serverNow));

    return {
        due: remaining <= WARNING_SECONDS,
        remaining,
        extendable: deadlines.idleEndsAt < deadlines.lifetimeEndsAt,
    };
}

/** Seconds as minutes and seconds, `4:05`. */
export function formatRemaining(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    return `${minutes}:${String(rest).padStart(2, '0')}`;
}

/** An instant in Unix seconds as a date and time in the interface's language. */
export function formatInstant(
    seconds: number,
    language: string,
    timeZone?: string,
): string {
    return new Intl.DateTimeFormat(language, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    }).format(new Date(seconds * 1000));
}
