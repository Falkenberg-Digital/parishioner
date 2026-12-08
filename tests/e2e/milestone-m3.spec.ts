import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

/** The number in a text such as "Bookings found: 12". */
function numberIn(text: string | null): string {
    return /(\d+)/.exec(text ?? '')?.[1] ?? '';
}

// Milestone M3, "One list, every view" (plan/phases.md): a saved list with criteria and columns
// shows a paged result with a total count; the same list drives a week view; opening the copied
// address in a new session restores the exact view; the traffic light and the catalogue show the
// same hit count.
test('one saved list drives its paged result, a week view kept by its address, and the same count in its light and the catalogue @M3', async ({
    page,
    browser,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-m3');
    const listName = `M3 ${Date.now().toString(36)}`;

    // A list with a criterion and a column of its own.
    await page.goto('/search/advanced?c[0][a]=title&c[0][o]=is_not_empty');
    await page.locator('[data-test="save-as-list"]').click();
    await expect(page).toHaveURL(/\/lists\/create\?/);
    await page.locator('#list-name').fill(listName);
    const columns = page.locator('[data-test="column-row"]');
    const defaults = await columns.count();
    await page.locator('[data-test="add-column"]').click();
    await expect(columns).toHaveCount(defaults + 1);
    await columns
        .last()
        .locator('[data-test="column-attribute"]')
        .selectOption('created_at');
    await columns.last().locator('[data-test="column-label"]').fill('Entered');
    await page.locator('[data-test="save-list"]').click();
    await expect(page).toHaveURL(/\/lists\/\d+$/);
    const id = /\/lists\/(\d+)$/.exec(page.url())?.[1] ?? '';

    // Its result is paged and counts the whole of it.
    await page.goto(`/lists/${id}?past=1`);
    const total = numberIn(
        await page.locator('[data-test="search-count"]').textContent(),
    );
    expect(Number(total)).toBeGreaterThan(0);
    await expect(page.locator('[data-test="page-of"]')).toBeVisible();
    await expect(
        page.locator('[data-test="result-column"]').last(),
    ).toContainText('Entered');
    await expect(
        page.locator('[data-test="found-booking"]').first(),
    ).toBeVisible();

    // The same list drives a week view, whose address holds the whole view.
    await page.goto(
        `/calendar/week?date=2026-12-20&list=${id}&colour=status&cancelled=1`,
    );
    await expect(page.locator('[data-test="calendar-list"]')).toHaveValue(id);
    await expect(
        page
            .locator('a[data-booking]')
            .filter({ hasText: 'E2E Concert' })
            .first(),
    ).toBeVisible();
    const address = page.url();
    const heading = await page.getByRole('heading', { level: 1 }).textContent();

    // Opened in a new session, the copied address shows the same view.
    const other = await browser.newContext();
    const second = await other.newPage();
    await signInAsAdministrator(second, messages, '', 'e2e-admin-m3');
    await second.goto(address);
    await expect(second).toHaveURL(address);
    await expect(second.getByRole('heading', { level: 1 })).toHaveText(
        heading ?? '',
    );
    await expect(second.locator('[data-test="calendar-list"]')).toHaveValue(id);
    await expect(
        second
            .locator('a[data-booking]')
            .filter({ hasText: 'E2E Concert' })
            .first(),
    ).toBeVisible();
    await other.close();

    // The catalogue and the traffic light of the list show the same hit count.
    await page.goto('/lists');
    await page.locator('[data-test="list-search"]').fill(listName);
    const entry = page.locator('[data-test="catalogue-list"]');
    await expect(entry).toHaveCount(1);
    const hits = numberIn(
        await entry.locator('[data-test="list-hits"]').textContent(),
    );
    expect(hits).not.toBe('');
    await entry.locator('[data-test="list-menu"]').click();
    await page.locator('[data-test="edit-light"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('[data-test="light-save"]').click();
    await expect(dialog).toHaveCount(0);
    // Other journeys add bookings in parallel, so the count is read again once the light is saved.
    const light = page
        .locator('[data-test="bar-light"]')
        .filter({ hasText: listName });
    const lightCount = messages['lists.light.count'].replace(':count', '');
    await expect(light).toContainText(lightCount);
    await expect(entry.locator('[data-test="traffic-light"]')).toContainText(
        lightCount,
    );
    const after = (text: string | null) =>
        numberIn((text ?? '').slice((text ?? '').indexOf(lightCount)));
    const shown = after(
        await entry.locator('[data-test="traffic-light"]').textContent(),
    );
    expect(shown).not.toBe('');
    expect(after(await light.textContent())).toBe(shown);

    // The light is removed again, so that the bar of other journeys stays as it was.
    await entry.locator('[data-test="list-menu"]').click();
    await page.locator('[data-test="edit-light"]').click();
    await dialog.locator('[data-test="light-delete"]').click();
    await expect(dialog).toHaveCount(0);
});
