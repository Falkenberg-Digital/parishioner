import { describe, expect, it } from 'vitest';
import { regionChoices } from './regions';

describe('the countries the settings offer @NFR-I18N-006', () => {
    it('names the countries the browser knows', () => {
        const choices = regionChoices('en', 'CH');

        expect(choices).toContainEqual({ code: 'CH', name: 'Switzerland' });
        expect(choices).toContainEqual({ code: 'DE', name: 'Germany' });
    });

    it('leaves out the codes that name no country', () => {
        const codes = regionChoices('en', 'CH').map((choice) => choice.code);

        expect(codes).not.toContain('EU');
        expect(codes).not.toContain('ZZ');
    });

    it('keeps the saved region even when the browser does not know it', () => {
        const choices = regionChoices('en', 'QQ');

        expect(choices).toContainEqual({ code: 'QQ', name: 'QQ' });
    });

    it('keeps the saved region in its own spelling', () => {
        const codes = regionChoices('en', 'ch').map((choice) => choice.code);

        expect(codes.filter((code) => code === 'CH')).toHaveLength(1);
        expect(codes).not.toContain('ch');
    });

    it('keeps the saved region without spaces around it', () => {
        const codes = regionChoices('en', ' ch ').map((choice) => choice.code);

        expect(codes.filter((code) => code === 'CH')).toHaveLength(1);
    });

    it('names the countries in the language of the reader', () => {
        const choices = regionChoices('de', 'CH');

        expect(choices).toContainEqual({ code: 'CH', name: 'Schweiz' });
    });

    it('sorts the choices by name', () => {
        const names = regionChoices('en', 'CH').map((choice) => choice.name);

        expect(names).toEqual(
            [...names].sort((left, right) => left.localeCompare(right, 'en')),
        );
    });
});
