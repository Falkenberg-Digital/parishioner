import { readFileSync } from 'node:fs';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { expectNoAxeViolations } from './axe';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

async function signIn(browser: Browser): Promise<Page> {
    const context = await browser.newContext({ locale: 'en' });
    const page = await context.newPage();
    await page.goto('/login');
    await page.getByLabel(messages['common.username']).fill('e2e-sessions');
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);

    return page;
}

// A user sees where they are signed in and ends the other session, which then asks for a sign-in.
test('ends a session on another device @NFR-SEC-004 @FR-USR-007', async ({
    browser,
}) => {
    const laptop = await signIn(browser);
    const sessions = laptop.locator('[data-test="session"]');
    await laptop.goto('/settings/sessions');
    const leftovers = laptop.locator('[data-test="end-other-sessions"]');
    if (await leftovers.isVisible()) {
        await leftovers.click();
    }
    await expect(sessions).toHaveCount(1);

    const phone = await signIn(browser);
    await laptop.reload();
    await expect(sessions).toHaveCount(2);
    await expect(
        laptop.getByText(messages['settings.sessions.current']),
    ).toHaveCount(1);
    await expectNoAxeViolations(laptop);

    await laptop
        .getByRole('button', { name: messages['settings.sessions.end'] })
        .click();
    await expect(sessions).toHaveCount(1);

    await phone.goto('/dashboard');
    await expect(phone).toHaveURL(/\/login$/);
    await laptop.goto('/dashboard');
    await expect(laptop).toHaveURL(/\/dashboard$/);
});
