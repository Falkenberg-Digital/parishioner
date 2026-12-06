import { describe, expect, it } from 'vitest';
import { parishReach } from './tenant';

describe('the parishes in reach @NFR-TEN-012', () => {
    it('names every parish when a grant covers the whole tenant', () => {
        expect(
            parishReach(
                { name: 'A', allParishes: true, parishes: ['Baden'] },
                'en',
                'All parishes',
            ),
        ).toBe('All parishes');
    });

    it('joins the listed parishes as the locale joins a list', () => {
        const tenant = {
            name: 'A',
            allParishes: false,
            parishes: ['Wettingen', 'Baden', 'Ennetbaden'],
        };

        expect(parishReach(tenant, 'en', 'All parishes')).toBe(
            'Wettingen, Baden, and Ennetbaden',
        );
        expect(parishReach(tenant, 'de-CH', 'Alle Pfarreien')).toBe(
            'Wettingen, Baden und Ennetbaden',
        );
    });

    it('shows nothing without a parish', () => {
        expect(
            parishReach(
                { name: 'A', allParishes: false, parishes: [] },
                'en',
                'All parishes',
            ),
        ).toBe('');
    });
});
