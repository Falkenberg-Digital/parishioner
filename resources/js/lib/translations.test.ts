import { describe, expect, it } from 'vitest';
import { translated } from './translations';

describe('translations', () => {
    it('counts only the languages offered', () => {
        const translations = {
            de: { text: 'Lektor', current: true, source: 'person' as const },
            it: { text: 'Lettore', current: false, source: 'machine' as const },
        };

        expect(translated(translations, ['de', 'fr'])).toBe(1);
        expect(translated(translations, ['de', 'fr', 'it'])).toBe(2);
        expect(translated({}, ['de'])).toBe(0);
    });
});
