import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('areas and equipment are added with a name in another language in one dialog, and a deactivated entry leaves the list @FR-ADM-018 @FR-BKG-006 @FR-ADM-017', async ({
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

    // The page of rooms and equipment follows the same pattern.
    const piece = `Screen ${Date.now().toString(36)}`;
    await page.goto('/resources');

    // One kind of resource at a time; the rooms are read-only rows.
    await page
        .getByRole('button', { name: messages['resources.rooms'], exact: true })
        .click();
    await expect(page.locator('[data-test="room-row"]').first()).toBeVisible();
    await expect(page.locator('main input[name="name"]')).toHaveCount(0);

    // Adding offers the names per language at once.
    await page
        .getByRole('button', {
            name: messages['resources.equipment'],
            exact: true,
        })
        .click();
    await page.locator('[data-test="add-equipment"]').click();
    await dialog.locator('#entry-name').fill(piece);
    await dialog.locator('[data-test="translations"] summary').click();
    await dialog
        .locator('[data-test="translations"] input')
        .first()
        .fill(`${piece} bis`);
    await dialog.locator('[data-test="save-entry"]').click();
    await expect(dialog).toHaveCount(0);
    const pieceRow = page
        .locator('[data-test="equipment-row"]')
        .filter({ hasText: piece });
    await expect(pieceRow).toHaveCount(1);

    // Editing is the same dialog, filled.
    await pieceRow.locator('[data-test="edit-entry"]').click();
    await dialog.locator('[data-test="translations"] summary').click();
    await expect(
        dialog.locator('[data-test="translations"] input').first(),
    ).toHaveValue(`${piece} bis`);

    // A deactivated piece is hidden until the switch shows it, last and labelled.
    await dialog.locator('[data-test="toggle-entry"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(pieceRow).toHaveCount(0);
    await page.locator('[data-test="show-deactivated"]').click();
    await expect(pieceRow).toContainText(messages['resources.deactivated']);
});
