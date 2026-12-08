import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';
import { expectNoAxeViolations } from './axe';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('a traffic light is made from the catalogue, stands in the bar of every page and opens its list @FR-LST-038 @FR-LST-066 @FR-LST-071 @FR-LST-072 @FR-LST-073 @FR-LST-074 @NFR-A11Y-002', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-lights');
    const listName = messages['lists.builtin.everything_current'];
    const bar = page.locator('[data-test="traffic-light-bar"]');
    const countPrefix = messages['lists.light.count'].replace(':count', '');

    // The catalogue offers a light on every list; a new one starts with the three proposed conditions.
    await page.goto('/lists');
    await page.locator('[data-test="list-search"]').fill(listName);
    const entry = page.locator('[data-test="catalogue-list"]');
    await expect(entry).toHaveCount(1);
    await entry.locator('[data-test="list-menu"]').click();
    await page.locator('[data-test="edit-light"]').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.locator('[data-test="light-save"]')).toBeVisible();
    // A light an interrupted run left behind is removed first.
    if ((await dialog.locator('[data-test="light-delete"]').count()) > 0) {
        await dialog.locator('[data-test="light-delete"]').click();
        await expect(dialog).toHaveCount(0);
        await entry.locator('[data-test="list-menu"]').click();
        await page.locator('[data-test="edit-light"]').click();
    }
    await expect(bar).toHaveCount(0);
    await expect(dialog.locator('[data-test="light-condition"]')).toHaveCount(
        3,
    );
    await expect(
        dialog.locator('[data-test="light-label"]').first(),
    ).toHaveValue(messages['lists.light.default.green']);
    await expectNoAxeViolations(page);

    // What does not hold is refused in words and the dialog stays open.
    await dialog.locator('[data-test="light-from"]').first().fill('1');
    await dialog.locator('[data-test="light-save"]').click();
    await expect(dialog.getByRole('alert').first()).toBeVisible();
    await dialog.locator('[data-test="light-from"]').first().fill('0');
    await dialog.locator('[data-test="light-save"]').click();
    await expect(dialog).toHaveCount(0);

    // The light stands in the row of its list and in the bar, with its label and the count.
    await expect(entry.locator('[data-test="traffic-light"]')).toContainText(
        countPrefix,
    );
    const light = bar.locator('[data-test="bar-light"]');
    await expect(light).toHaveCount(1);
    await expect(light).toContainText(listName);
    await expect(light).toContainText(countPrefix);
    await expectNoAxeViolations(page);

    // The bar is on every page, and its light opens the list as the list is stored.
    await page.goto('/dashboard');
    await expect(light).toHaveCount(1);
    await light.click();
    await expect(page).toHaveURL(/\/lists\/\d+$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(listName);
    await expect(page.locator('[data-test="own-light"]')).toBeVisible();

    // The page of the list opens the same dialog; a condition without a colour leaves the bar.
    await page.locator('[data-test="more-actions"]').click();
    await page.locator('[data-test="edit-light"]').click();
    for (const colour of await dialog
        .locator('[data-test="light-colour"] [data-colour="hidden"]')
        .all()) {
        await colour.check();
    }
    await dialog.locator('[data-test="light-save"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(bar).toHaveCount(0);
    await expect(
        page.locator('[data-test="own-light"] [data-test="traffic-light"]'),
    ).toHaveAttribute('data-colour', 'hidden');

    // Removed, the light is gone.
    await page.locator('[data-test="more-actions"]').click();
    await page.locator('[data-test="edit-light"]').click();
    await dialog.locator('[data-test="light-delete"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('[data-test="own-light"]')).toHaveCount(0);
});
