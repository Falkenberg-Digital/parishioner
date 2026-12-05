import { describe, expect, it } from 'vitest';
import { getInitials, initialsApi } from './initials';
import { cn, toUrl } from './utils';

describe('cn', () => {
    it('merges classes and lets later Tailwind classes win', () => {
        expect(
            cn(
                'p-2',
                false,
                ['text-sm', { hidden: true, block: false }],
                'p-4',
            ),
        ).toBe('text-sm hidden p-4');
    });
});

describe('toUrl', () => {
    it('accepts a string or a route object', () => {
        expect(toUrl('/a')).toBe('/a');
        expect(toUrl({ url: '/b', method: 'get' })).toBe('/b');
    });
});

describe('getInitials @NFR-I18N-013', () => {
    it.each([
        [undefined, ''],
        ['', ''],
        ['   ', ''],
        ['anna', 'A'],
        ['Anna Maria Muster', 'AM'],
        ['  élodie   zürcher ', 'ÉZ'],
        ['😀 Smile', '😀S'],
    ])('initials of %s are %s', (name, expected) => {
        expect(getInitials(name)).toBe(expected);
        expect(initialsApi().getInitials(name)).toBe(expected);
    });
});
