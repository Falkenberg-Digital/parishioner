import { expect, test, type Page } from '@playwright/test';
import { totp } from './totp';

/** The administrators of the journeys, as `EndToEndSeeder::ADMINISTRATORS` seeds them. */
export type Administrator =
    | 'e2e-admin'
    | 'e2e-admin-documents'
    | 'e2e-admin-lists'
    | 'e2e-admin-lights'
    | 'e2e-admin-personal';

/**
 * Signs in as an administrator (`e2e-admin` unless another is named) with the second factor on the page's current tenant, in the language whose
 * messages are given. A code is accepted once: when an earlier run in the same 30 seconds has used
 * it, this waits for the next one. The sign-in is not time of the test: its whole duration is given
 * to the test on top of its own.
 */
export async function signInAsAdministrator(
    page: Page,
    messages: Record<string, string>,
    origin = '',
    username: Administrator = 'e2e-admin',
): Promise<void> {
    const started = Date.now();
    let given = 0;
    await page.goto(`${origin}/login`);
    await page.getByLabel(messages['common.username']).fill(username);
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/two-factor-challenge/);
    for (
        let attempt = 0;
        attempt < 3 && /two-factor-challenge/.test(page.url());
        attempt++
    ) {
        if (attempt > 0) {
            // Waiting for the next code is not time of the test: several tests sign in as this
            // account at once, and each code is accepted once.
            const wait = 30_000 - (Date.now() % 30_000) + 500;
            test.info().setTimeout(test.info().timeout + wait);
            given += wait;
            await page.waitForTimeout(wait);
        }
        await page.getByRole('textbox').fill('');
        await page.getByRole('textbox').pressSequentially(totp());
        await page
            .getByRole('button', { name: messages['common.continue'] })
            .click();
        await page
            .waitForURL(/\/dashboard$/, { timeout: 5_000 })
            .catch(() => undefined);
    }
    await expect(page).toHaveURL(/\/dashboard$/);
    test.info().setTimeout(test.info().timeout + Date.now() - started - given);
}
