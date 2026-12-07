import { describe, expect, it } from 'vitest';
import { lightAt, lightReason, lightTone, nextBoundary } from './lights';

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

    it('@FR-LST-038 picks the condition of a draft that applies to a count, and none below the lowest boundary', () => {
        const draft = [
            { from: 4, colour: 'red' as const, label: 'Many' },
            { from: 0, colour: 'green' as const, label: 'Nothing open' },
            { from: 1, colour: 'amber' as const, label: 'A few' },
        ];

        expect(lightAt(draft, 0)).toMatchObject({
            label: 'Nothing open',
            from: 0,
            until: 0,
        });
        expect(lightAt(draft, 3)).toMatchObject({
            label: 'A few',
            from: 1,
            until: 3,
        });
        expect(lightAt(draft, 99)).toMatchObject({
            label: 'Many',
            colour: 'red',
            until: null,
        });
        expect(
            lightAt([{ from: 2, colour: 'red', label: 'Late' }], 1),
        ).toBeNull();
        expect(
            lightAt(
                [{ from: Number.NaN, colour: 'red', label: 'Unfinished' }],
                5,
            ),
        ).toBeNull();
    });
});
