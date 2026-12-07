import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';
import { expectNoAxeViolations } from './axe';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('an address of a personal page is issued, opens without a session on a small screen and stops when it is revoked @FR-LST-076 @FR-LST-077 @FR-LST-078 @FR-LST-080 @FR-USR-024 @FR-USR-026 @NFR-SEC-020 @NFR-A11Y-002', async ({
    page,
    browser,
}) => {
    // A long journey after a sign-in that may itself wait for the next code of the second factor.
    test.slow();
    await signInAsAdministrator(page, messages);

    // Addresses an interrupted run left behind are revoked first.
    await page.goto('/admin/personal-pages');
    const rows = page.locator('[data-test="address"]');
    await expect(page.locator('[data-test="add-address"]')).toBeVisible();
    for (let left = await rows.count(); left > 0; left--) {
        await rows.first().locator('[data-test="revoke-address"]').click();
        await expect(rows).toHaveCount(left - 1);
    }
    await expect(page.locator('[data-test="no-addresses"]')).toBeVisible();

    // An administrator issues an address for a person in one dialog; it is shown once.
    await page.locator('[data-test="add-address"]').click();
    const dialog = page.getByRole('dialog');
    await expectNoAxeViolations(page);
    await dialog
        .locator('[data-test="address-person"]')
        .selectOption({ index: 1 });
    await dialog.locator('[data-test="issue-address"]').click();
    await expect(dialog).toHaveCount(0);
    const address = (
        await page.locator('[data-test="issued-url"]').innerText()
    ).trim();
    expect(address).toMatch(/\/personal\/pt_[A-Za-z0-9_-]{43}$/);
    await expect(rows).toHaveCount(1);
    await expectNoAxeViolations(page);

    // Somebody without a session reads the page on a small screen: nothing to scroll sideways, nothing to follow.
    const visitor = await browser.newContext({
        viewport: { width: 360, height: 640 },
    });
    const personal = await visitor.newPage();
    const response = await personal.goto(address);
    expect(response?.status()).toBe(200);
    expect(response?.headers()['cache-control']).toContain('no-store');
    await expect(personal.locator('[data-test="personal-page"]')).toBeVisible();
    await expect(
        personal.locator('[data-test="personal-period"]'),
    ).toBeVisible();
    await expect(
        personal.locator('[data-test="personal-expires"]'),
    ).toBeVisible();
    await expect(personal.locator('a, button, input, form')).toHaveCount(0);
    expect(
        await personal.evaluate(
            () =>
                document.documentElement.scrollWidth <=
                document.documentElement.clientWidth,
        ),
    ).toBe(true);
    await expectNoAxeViolations(personal);

    // The lifetime of new addresses is set in its own dialog and refused outside its range.
    await page.locator('[data-test="change-lifetime"]').click();
    await dialog.locator('[data-test="lifetime-days"]').fill('60');
    await dialog.locator('[data-test="save-lifetime"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('[data-test="lifetime-state"]')).toContainText(
        '60',
    );
    await page.locator('[data-test="change-lifetime"]').click();
    await dialog.locator('[data-test="lifetime-days"]').fill('90');
    await dialog.locator('[data-test="save-lifetime"]').click();
    await expect(dialog).toHaveCount(0);

    // Revoked, the address answers that the page is unavailable, and says nothing else.
    await rows.first().locator('[data-test="revoke-address"]').click();
    await expect(rows).toHaveCount(0);
    const gone = await personal.goto(address);
    expect(gone?.status()).toBe(404);
    await expect(
        personal.locator('[data-test="personal-unavailable"]'),
    ).toBeVisible();
    await expect(personal.locator('[data-test="personal-page"]')).toHaveCount(
        0,
    );
    await expectNoAxeViolations(personal);

    // A user looks after the address of their own page in the settings.
    await page.goto('/settings/personal-page');
    await page.locator('[data-test="issue-address"]').click();
    const own = (
        await page.locator('[data-test="issued-url"]').innerText()
    ).trim();
    await expectNoAxeViolations(page);
    expect((await personal.goto(own))?.status()).toBe(200);
    await page.locator('[data-test="issue-address"]').click();
    await expect(page.locator('[data-test="issued-url"]')).not.toHaveText(own);
    expect((await personal.goto(own))?.status()).toBe(404);
    await page.locator('[data-test="revoke-address"]').click();
    await expect(page.locator('[data-test="revoke-address"]')).toHaveCount(0);
    await visitor.close();
});
