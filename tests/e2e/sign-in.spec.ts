import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { expectNoAxeViolations } from './axe';

const catalogue = (locale: string): Record<string, string> =>
    JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8')) as Record<
        string,
        string
    >;

// The sign-in journey in every shipped locale and in the pseudo-locale, which lengthens every text
// by 40 % to find clipped layouts (NFR-I18N-017).
for (const [acceptLanguage, lang, file] of [
    ['en', 'en', 'en'],
    ['de-CH', 'de', 'de_CH'],
    ['fr-CH', 'fr', 'fr'],
    ['it-CH', 'it', 'it'],
    ['en-XA', 'en-XA', 'en_XA'],
] as const) {
    test(`signs in with the ${acceptLanguage} interface @NFR-MNT-005 @NFR-I18N-017`, async ({
        browser,
    }) => {
        const context = await browser.newContext({ locale: acceptLanguage });
        const page = await context.newPage();
        const messages = catalogue(file);

        await page.goto('/login');
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        const submit = page.getByRole('button', {
            name: messages['signin.submit'],
        });
        await expect(submit).toBeVisible();
        await expectNoAxeViolations(page);

        await page
            .getByLabel(messages['common.username'])
            .fill(`e2e-${file.toLowerCase().replace('_', '-')}`);
        await page
            .getByLabel(messages['common.password'], { exact: true })
            .fill('parishioner-dev');
        await submit.click();
        await expect(page).toHaveURL(/\/dashboard$/);
        await expectNoAxeViolations(page);
        await context.close();
    });
}
