import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import TranslationFields from './TranslationFields.svelte';

describe('TranslationFields @NFR-I18N-003', () => {
    it('offers an optional field per language with the original as its placeholder', async () => {
        const { container } = render(TranslationFields, {
            props: {
                id: 'role-7',
                locales: ['de', 'fr'],
                translations: {
                    fr: { text: 'Chantre', current: true, source: 'person' },
                },
                original: 'Kantor',
                maxlength: 100,
            },
        });

        const german = screen.getByLabelText('Deutsch') as HTMLInputElement;
        const french = screen.getByLabelText('Français') as HTMLInputElement;
        expect([
            german.name,
            german.value,
            german.placeholder,
            german.required,
        ]).toEqual(['translations[de]', '', 'Kantor', false]);
        expect([french.name, french.value, french.lang]).toEqual([
            'translations[fr]',
            'Chantre',
            'fr',
        ]);
        expect(container.querySelector('summary')?.textContent).toContain(
            '(1)',
        );
        await expectNoAxeViolations(container);
    });

    it('marks an outdated or automatic translation and shows its error', () => {
        render(TranslationFields, {
            props: {
                id: 'role-7',
                locales: ['it'],
                translations: {
                    it: { text: 'Cantore', current: false, source: 'machine' },
                },
                original: 'Kantor',
                maxlength: 100,
                errors: { 'translations.it': 'The translation is too long.' },
            },
        });

        expect(screen.getByText('Outdated')).toBeTruthy();
        expect(screen.getByText('Translated automatically')).toBeTruthy();
        expect(screen.getByRole('alert').textContent).toBe(
            'The translation is too long.',
        );
    });
});
