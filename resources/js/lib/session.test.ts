import { describe, expect, it } from 'vitest';
import {
    formatInstant,
    formatRemaining,
    sessionWarning,
    WARNING_SECONDS,
} from './session';

const deadlines = { now: 1_000, idleEndsAt: 10_000, lifetimeEndsAt: 50_000 };

describe('sessionWarning @NFR-A11Y-014', () => {
    it('has nothing to say without a signed-in session', () => {
        expect(sessionWarning(null, 1_000)).toBeNull();
    });

    it('is due five minutes before the earlier deadline, not before', () => {
        expect(WARNING_SECONDS).toBe(300);
        expect(sessionWarning(deadlines, 10_000 - 301)).toEqual({
            due: false,
            remaining: 301,
            extendable: true,
        });
        expect(sessionWarning(deadlines, 10_000 - 300)).toEqual({
            due: true,
            remaining: 300,
            extendable: true,
        });
    });

    it('counts whole seconds and stops at zero', () => {
        expect(sessionWarning(deadlines, 9_999.4)?.remaining).toBe(0);
        expect(sessionWarning(deadlines, 9_998.5)?.remaining).toBe(1);
        expect(sessionWarning(deadlines, 12_000)?.remaining).toBe(0);
    });

    it('cannot be extended when the lifetime ends first', () => {
        const ending = {
            now: 1_000,
            idleEndsAt: 50_000,
            lifetimeEndsAt: 10_000,
        };

        expect(sessionWarning(ending, 9_900)).toEqual({
            due: true,
            remaining: 100,
            extendable: false,
        });
        expect(
            sessionWarning({ ...ending, idleEndsAt: 10_000 }, 9_900)
                ?.extendable,
        ).toBe(false);
    });
});

describe('formatRemaining', () => {
    it.each([
        [0, '0:00'],
        [5, '0:05'],
        [65, '1:05'],
        [300, '5:00'],
    ])('writes %i seconds as %s', (seconds, text) => {
        expect(formatRemaining(seconds)).toBe(text);
    });
});

describe('formatInstant @NFR-I18N-004', () => {
    it('writes the date and time in the language of the interface', () => {
        expect(formatInstant(1_796_630_400, 'en', 'UTC')).toBe(
            'Dec 7, 2026, 8:00 AM',
        );
        expect(formatInstant(1_796_630_400, 'de-CH', 'Europe/Zurich')).toBe(
            '07.12.2026, 09:00',
        );
    });
});
