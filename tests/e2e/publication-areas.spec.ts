import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('an administrator adds an area with a name in another language in one dialog, and a deactivated area leaves the list @FR-ADM-018 @FR-ADM-017', async ({
    page,
}) => {
    const name = `Area ${Date.now().toString(36)}`;
    await signInAsAdministrator(page, messages);
    await page.goto('/admin/publication-areas');

    // Adding offers the names per language at once.
    await page.locator('[data-test="add-area"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('#area-name').fill(name);
    await dialog.locator('[data-test="translations"] summary').click();
    const other = dialog.locator('[data-test="translations"] input').first();
    await other.fill(`${name} bis`);
    await dialog.locator('[data-test="save-area"]').click();
    await expect(dialog).toHaveCount(0);
    const row = page.locator('[data-test="area"]').filter({ hasText: name });
    await expect(row).toHaveCount(1);

    // Editing is the same dialog, filled.
    await row.locator('[data-test="edit-area"]').click();
    await dialog.locator('[data-test="translations"] summary').click();
    await expect(
        dialog.locator('[data-test="translations"] input').first(),
    ).toHaveValue(`${name} bis`);

    // A deactivated area is hidden until the switch shows it, last and labelled.
    await dialog.locator('[data-test="toggle-area"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveCount(0);
    await page.locator('[data-test="show-deactivated"]').click();
    await expect(row).toContainText(messages['catalogs.deactivated']);
});
