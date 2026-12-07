import { readFileSync } from 'node:fs';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

type Messages = Record<string, string>;

const en = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Messages;
const de = JSON.parse(readFileSync('lang/de.json', 'utf8')) as Messages;

async function open(browser: Browser, locale: string): Promise<Page> {
    const context = await browser.newContext({ locale });

    return context.newPage();
}

async function signIn(
    page: Page,
    messages: Messages,
    origin: string,
    username: string,
): Promise<void> {
    await page.goto(`${origin}/login`);
    await page.getByLabel(messages['common.username']).fill(username);
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

// Milestone M1: two tenants on two host names, one English and one German; an administrator of
// tenant B signs in with a second factor and grants a permission; the change is audited with actor
// and time; the user's next request reflects it; and nothing of tenant B is reachable from tenant A.
test('two tenants, one boundary @M1 @NFR-TEN-001', async ({
    browser,
    baseURL,
}) => {
    // Tenant A is the configured base; tenant B is the same address on its own host name.
    const A = new URL(baseURL ?? '').origin;
    const B = A.replace('tenant-a', 'tenant-b');
    // Each tenant on its own host name, in its own language.
    const english = await open(browser, 'en');
    await english.goto(`${A}/login`);
    await expect(english.locator('html')).toHaveAttribute('lang', /^en/);
    await expect(
        english.getByRole('button', { name: en['signin.submit'] }),
    ).toBeVisible();

    const user = await open(browser, 'de-CH');
    await signIn(user, de, B, 'e2e-m1');
    await expect(user.locator('html')).toHaveAttribute('lang', /^de/);
    const identity = user.locator('[data-test="tenant-identity"]');
    await expect(identity).toContainText('tenant-b');
    await expect(identity).not.toContainText(de['shell.all_parishes']);

    // The administrator of tenant B grants a permission.
    const admin = await open(browser, 'de-CH');
    await signInAsAdministrator(admin, de, B);
    await admin.goto(`${B}/admin/accounts`);
    await admin.getByRole('link', { name: 'E2E m1' }).click();
    await admin
        .getByLabel(de['permission.news.manage'], { exact: true })
        .selectOption('all');
    await admin.locator('[data-test="save-permissions"]').click();
    await expect(
        admin.getByText(de['admin.accounts.permissions_saved']),
    ).toBeVisible();

    // The change is audited with actor and time.
    await admin.goto(`${B}/admin/audit`);
    const record = admin
        .locator('[data-test="audit-record"]')
        .filter({ hasText: de['audit.action.accounts.permissions-changed'] })
        .first();
    await record.locator('[data-test="audit-toggle"]').click();
    await expect(record).toContainText('e2e-admin');
    await expect(record).toContainText('e2e-m1');
    await expect(record).toContainText('news.manage');
    await expect(record.locator('td').first()).toHaveText(/\d{1,2}:\d{2}/);

    // The user's next request reflects it, without a new sign-in.
    await user.reload();
    await expect(identity).toContainText(de['shell.all_parishes']);

    // Tenant B's sessions are not tenant A's: the same browser is signed out there.
    await user.goto(`${A}/dashboard`);
    await expect(user).toHaveURL(`${A}/login`);
    await admin.goto(`${A}/admin/accounts`);
    await expect(admin).toHaveURL(`${A}/login`);
});
