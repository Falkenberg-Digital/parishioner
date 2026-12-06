import { expect, type Page } from '@playwright/test';
import { totp } from './totp';

/**
 * Signs in as `e2e-admin` with the second factor on the page's current tenant, in the language whose
 * messages are given. A code is accepted once: when an earlier run in the same 30 seconds has used
 * it, this waits for the next one.
 */
export async function signInAsAdministrator(
    page: Page,
    messages: Record<string, string>,
    origin = '',
): Promise<void> {
    await page.goto(`${origin}/login`);
    await page.getByLabel(messages['common.username']).fill('e2e-admin');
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
            await page.waitForTimeout(30_000 - (Date.now() % 30_000) + 500);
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
}
