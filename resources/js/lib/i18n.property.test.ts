import fc from 'fast-check';
import { describe, expect, it } from 'vitest';
import { choosePlural, replacePlaceholders, translate } from './i18n';

const name = fc.stringMatching(/^[a-z][a-z0-9_]{0,10}$/);
const plain = fc
    .string()
    .filter((text) => !text.includes(':') && !text.includes('|'));

describe('i18n properties @NFR-I18N-001', () => {
    it('leaves text without placeholders unchanged', () => {
        fc.assert(
            fc.property(
                plain,
                fc.dictionary(name, fc.string()),
                (text, replacements) => {
                    expect(replacePlaceholders(text, replacements)).toBe(text);
                },
            ),
        );
    });

    it('inserts a lower-case placeholder value verbatim', () => {
        fc.assert(
            fc.property(plain, name, plain, (prefix, key, value) => {
                expect(
                    replacePlaceholders(`${prefix}:${key} `, { [key]: value }),
                ).toBe(`${prefix}${value} `);
            }),
        );
    });

    it('always picks one of the forms', () => {
        fc.assert(
            fc.property(
                fc.array(plain, { minLength: 1, maxLength: 4 }),
                fc.nat(1000),
                (forms, count) => {
                    expect(forms).toContain(
                        choosePlural(forms.join('|'), count),
                    );
                },
            ),
        );
    });

    it('renders a missing key as itself', () => {
        fc.assert(
            fc.property(plain, (key) => {
                expect(translate({}, key)).toBe(key);
            }),
        );
    });
});
