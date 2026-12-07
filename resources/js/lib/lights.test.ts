import { describe, expect, it } from 'vitest';
import { lightReason, lightTone, nextBoundary } from './lights';

describe('traffic lights', () => {
    it('@FR-LST-068 gives green, amber and red a status tone and a hidden condition none', () => {
        expect(lightTone('green')).toBe('success');
        expect(lightTone('amber')).toBe('warning');
        expect(lightTone('red')).toBe('danger');
        expect(lightTone('hidden')).toBeNull();
    });

    it('@FR-LST-075 says why a condition applies: from its boundary up to the next one', () => {
        expect(lightReason({ from: 4, until: null })).toBe(
            'applies from 4 bookings',
        );
        expect(lightReason({ from: 1, until: 3 })).toBe(
            'applies from 1 to 3 bookings',
        );
        expect(lightReason({ from: 0, until: 0 })).toBe(
            'applies at 0 bookings',
        );
    });

    it('proposes the lowest boundary that is still free for a new condition', () => {
        expect(nextBoundary([])).toBe(0);
        expect(nextBoundary([{ from: 0 }, { from: 1 }, { from: 4 }])).toBe(2);
        expect(nextBoundary([{ from: 3 }])).toBe(0);
    });
});
