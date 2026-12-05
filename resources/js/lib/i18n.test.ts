import { describe, expect, it } from 'vitest';
import messages from '../../../lang/en.json';
import {
    choosePlural,
    locale,
    replacePlaceholders,
    t,
    tc,
    translate,
    translateChoice,
} from './i18n';

describe('replacePlaceholders @NFR-I18N-001', () => {
    it.each([
        ['Hello :name', { name: 'anna' }, 'Hello anna'],
        ['Hello :Name', { name: 'anna' }, 'Hello Anna'],
        ['Hello :NAME', { name: 'anna' }, 'Hello ANNA'],
        ['Hello :name', { NAME: 'anna' }, 'Hello anna'],
        ['Hello :name', {}, 'Hello :name'],
        [':count items', { count: 3 }, '3 items'],
        ['Time 10:30', { 30: 'x' }, 'Time 10:30'],
        [':a and :b', { a: 1, b: 2 }, '1 and 2'],
        ['Ünïcode :x', { x: 'é' }, 'Ünïcode é'],
        ['Cap :X', { x: 'é' }, 'Cap É'],
        ['Mixed :nAme', { name: 'anna' }, 'Mixed anna'],
        ['Snake :first_name', { first_name: 'Anna' }, 'Snake Anna'],
    ])('replaces %s with %o', (text, replacements, expected) => {
        expect(replacePlaceholders(text, replacements)).toBe(expected);
    });

    it('defaults to no replacements', () => {
        expect(replacePlaceholders('Hello :name')).toBe('Hello :name');
    });
});

describe('choosePlural @NFR-I18N-001', () => {
    it.each([
        ['one|many', 1, 'one'],
        ['one|many', 0, 'many'],
        ['one|many', 2, 'many'],
        ['only', 5, 'only'],
        ['{0} none|{1} one|[2,*] many', 0, 'none'],
        ['{0} none|{1} one|[2,*] many', 1, 'one'],
        ['{0} none|{1} one|[2,*] many', 7, 'many'],
        ['[0,1] few|[2,5] some|[6,*] lots', 4, 'some'],
        ['[0,1] few|[2,5] some', 9, 'some'],
        ['{0} none|item|items', 0, 'none'],
        ['{0} none|item|items', 1, 'item'],
        ['{0} none|item|items', 3, 'items'],
    ])('picks the form of %s for %i', (text, count, expected) => {
        expect(choosePlural(text, count)).toBe(expected);
    });
});

describe('translate @NFR-I18N-001', () => {
    const catalogue = {
        'a.hello': 'Hello :name',
        'a.items': '{0} No items|{1} One item|[2,*] :count items',
    };

    it('translates a key with replacements', () => {
        expect(translate(catalogue, 'a.hello', { name: 'Anna' })).toBe(
            'Hello Anna',
        );
    });

    it('renders a missing key as the key itself', () => {
        expect(translate(catalogue, 'a.missing')).toBe('a.missing');
        expect(translate(catalogue, 'toString')).toBe('toString');
        expect(translateChoice(catalogue, 'constructor', 1)).toBe(
            'constructor',
        );
    });

    it('translates plural forms and replaces :count', () => {
        expect(translateChoice(catalogue, 'a.items', 0)).toBe('No items');
        expect(translateChoice(catalogue, 'a.items', 1)).toBe('One item');
        expect(translateChoice(catalogue, 'a.items', 5)).toBe('5 items');
        expect(
            translateChoice(catalogue, 'a.items', 5, { count: 'five' }),
        ).toBe('five items');
        expect(translateChoice(catalogue, 'a.unknown', 2)).toBe('a.unknown');
    });
});

describe('t and tc read the shared catalogue @NFR-I18N-002', () => {
    it('translates from the current locale', () => {
        expect(t('signin.submit')).toBe(messages['signin.submit']);
        expect(t('no.such.key')).toBe('no.such.key');
        expect(tc('no.such.key', 2, { x: 1 })).toBe('no.such.key');
        expect(tc('no.such.key', 2)).toBe('no.such.key');
        expect(locale()).toBe('en');
    });
});
