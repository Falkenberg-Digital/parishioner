import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

// A day and a word of its own for each run, so a run never meets an earlier one.
const day = new Date(
    Date.UTC(2041, 0, 1) + (Math.floor(Date.now() / 1000) % 3000) * 86_400_000,
)
    .toISOString()
    .slice(0, 10);
const word = `Quick${Date.now().toString(36)}`;

/** Saves a new event with the title, organized by the person at the position of the choice. */
async function book(
    page: Page,
    title: string,
    from: string,
    organizer: number,
): Promise<void> {
    await page.goto('/bookings/create');
    await page.locator('#booking-title').fill(title);
    await page.locator('#booking-start').fill(`${day}T${from}:00`);
    await page.locator('#booking-end').fill(`${day}T${from}:30`);
    await page.locator('#booking-status').selectOption('planned');
    await page.locator('#booking-organizer').selectOption({ index: organizer });
    await page.locator('input[name="parishes[]"]').first().check();
    await page.locator('[data-test="save-booking"]').click();
    await expect(page).toHaveURL(/\/bookings\/\d+$/);
}

test('the field in the top bar finds a booking, a filter narrows the hits, and they are carried over into the advanced search @FR-SRC-024 @FR-SRC-026 @FR-SRC-028 @FR-SRC-030 @FR-SRC-031', async ({
    page,
}) => {
    await page.goto('/login');
    await page.getByLabel(messages['common.username']).fill('e2e-m2');
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
    await book(page, `${word} one`, '09', 1);
    await book(page, `${word} two`, '11', 2);

    // The key "/" leads into the field of the page; submitting it opens the search.
    await page.goto('/dashboard');
    const field = page.locator('[data-test="quick-search-text"]');
    await expect(field).toBeVisible();
    await page.locator('main').press('/');
    await expect(field).toBeFocused();
    await field.fill(word.toLowerCase());
    await field.press('Enter');
    await expect(page).toHaveURL(
        new RegExp(`/search\\?q=${word.toLowerCase()}$`),
    );
    await expect(field).toHaveValue(word.toLowerCase());

    // The overview groups the hits by kind; the kind shows all of its own.
    const hits = page.locator('[data-test="quick-hit"]');
    await expect(page.locator('[data-test="quick-group"]')).toHaveCount(1);
    await expect(hits).toHaveCount(2);
    await expect(hits.nth(0)).toContainText(`${word} one`);
    await page
        .locator('[data-test="quick-kind"][data-kind="bookings"]')
        .click();
    await expect(page).toHaveURL(/kind=bookings/);
    await expect(page.locator('[data-test="quick-count"]')).toContainText('2');

    // A filter narrows the hits, is in the address, and is taken back by its chip.
    const person = page.locator('[data-test="quick-filter"][data-filter="fn"]');
    await person.selectOption({ index: 1 });
    await expect(page).toHaveURL(/fn=\d+/);
    await expect(hits).toHaveCount(1);
    await expect(page.locator('[data-test="quick-chip"]')).toHaveCount(1);
    await page.reload();
    await expect(hits).toHaveCount(1);
    await page.locator('[data-test="quick-remove-filter"]').click();
    await expect(hits).toHaveCount(2);
    await expect(page).not.toHaveURL(/fn=/);

    // A hit opens its booking, which leads back to the hits.
    await hits.nth(1).locator('a').click();
    await expect(page).toHaveURL(/\/bookings\/\d+\?from=/);
    await expect(
        page.getByRole('heading', { name: `${word} two` }),
    ).toBeVisible();
    await page.locator('[data-test="back-to-result"]').click();
    await expect(hits).toHaveCount(2);

    // The advanced search takes the text over as a criterion and finds the same bookings.
    await page.locator('[data-test="quick-to-criteria"]').click();
    await expect(page).toHaveURL(/\/search\/advanced\?/);
    await expect(page.locator('[data-test="search-row"]')).toHaveCount(1);
    await expect(page.locator('[data-test="found-booking"]')).toHaveCount(2);

    // A text that nothing holds says so and offers the advanced search.
    await field.fill(`${word}x`);
    await field.press('Enter');
    await expect(page.locator('[data-test="quick-nothing"]')).toBeVisible();
    await expect(page.locator('[data-test="advanced-search"]')).toBeVisible();
});
