import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

// A day of its own for each run, far from the seeded booking, so a run never meets an earlier one.
const day = new Date(
    Date.UTC(2031, 0, 1) + (Math.floor(Date.now() / 1000) % 3000) * 86_400_000,
)
    .toISOString()
    .slice(0, 10);
const run = Date.now().toString(36);

/** Signs in as the account of this milestone, which may create and edit bookings. */
async function signIn(page: Page): Promise<void> {
    await page.goto('/login');
    await page.getByLabel(messages['common.username']).fill('e2e-m2');
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

/** Fills the form of a new event in the foyer. */
async function fill(
    page: Page,
    title: string,
    from: string,
    until: string,
    status: string,
): Promise<void> {
    await page.goto('/bookings/create');
    await page.locator('#booking-title').fill(title);
    await page.locator('#booking-description').fill('M2 note');
    await page.locator('#booking-start').fill(`${day}T${from}`);
    await page.locator('#booking-end').fill(`${day}T${until}`);
    await page.locator('#booking-status').selectOption(status);
    await page.locator('#booking-organizer').selectOption({ index: 1 });
    await page.locator('input[name="parishes[]"]').first().check();
    await page.getByRole('checkbox', { name: /Foyer/ }).check();
}

/** Saves the form, confirms its warnings when it shows some, and answers whether the booking was saved. */
async function save(page: Page): Promise<boolean> {
    for (let attempt = 0; attempt < 2; attempt++) {
        const answered = page.waitForResponse(
            (response) => response.request().method() !== 'GET',
        );
        await page.locator('[data-test="save-booking"]').click();
        await (await answered).finished();
        // The form is free again when the answer is on the page; a saved booking shows its own page.
        await expect(
            page
                .locator('[data-test="save-booking"]:enabled')
                .or(page.locator('[data-test="edit-booking"]')),
        ).toBeVisible();
        await page.waitForLoadState('networkidle');
        if (/\/bookings\/\d+$/.test(page.url())) {
            return true;
        }
        if (
            (await page.locator('[data-test="booking-warnings"]').count()) === 0
        ) {
            return false;
        }
        // What was entered is still there when the form asks for a confirmation.
        await expect(page.locator('#booking-title')).toHaveValue(/^M2 /);
        await expect(page.locator('#booking-description')).toHaveValue(
            'M2 note',
        );
    }

    return false;
}

async function setStatus(page: Page, status: string): Promise<boolean> {
    await page.locator('[data-test="edit-booking"]').click();
    await expect(page).toHaveURL(/\/bookings\/\d+\/edit$/);
    await page.locator('#booking-status').selectOption(status);

    return save(page);
}

// Milestone M2: create a booking with a room, see it in the list, see a conflicting booking
// reported, two confirmations of overlapping bookings at the same moment let exactly one succeed,
// and a cancelled booking frees its room.
test('no double booking @M2 @FR-BKG-014 @FR-BKG-015 @FR-BKG-038', async ({
    page,
    browser,
}) => {
    await signIn(page);

    // A booking with a room, seen in the list.
    await fill(page, `M2 Rehearsal ${run}`, '09:00', '11:00', 'confirmed');
    expect(await save(page)).toBe(true);
    const rehearsal = page.url();
    const list = `/bookings?q=${encodeURIComponent(`M2 Rehearsal ${run}`)}`;
    await page.goto(list);
    const row = page
        .locator('[data-test="found-booking"]')
        .filter({ hasText: `M2 Rehearsal ${run}` });
    await expect(row).toContainText('FOYER');
    await expect(row).toContainText(messages['bookings.status.confirmed']);

    // A second booking in the same room at the same time is refused, and the form names the first.
    await fill(page, `M2 Meeting ${run}`, '10:00', '12:00', 'confirmed');
    expect(await save(page)).toBe(false);
    await expect(page.locator('main')).toContainText(`M2 Rehearsal ${run}`);
    await expect(page).toHaveURL(/\/bookings\/create$/);

    // Two planned bookings overlap in the afternoon; both are confirmed at the same moment.
    await fill(page, `M2 Choir ${run}`, '14:00', '16:00', 'planned');
    expect(await save(page)).toBe(true);
    const choir = page.url();
    await fill(page, `M2 Youth ${run}`, '15:00', '17:00', 'planned');
    expect(await save(page)).toBe(true);
    const youth = page.url();

    // A session of its own, so that each of the two receives its own answer.
    const other = await (await browser.newContext()).newPage();
    await signIn(other);
    const forms: [Page, string][] = [
        [page, choir],
        [other, youth],
    ];
    for (const [form, booking] of forms) {
        await form.goto(`${booking}/edit`);
        await form.locator('#booking-status').selectOption('confirmed');
    }
    const saved = await Promise.all(forms.map(([form]) => save(form)));
    expect(saved.filter(Boolean)).toHaveLength(1);
    const loser = forms[saved[0] ? 1 : 0];
    await expect(loser[0].locator('main')).toContainText(
        saved[0] ? `M2 Choir ${run}` : `M2 Youth ${run}`,
    );
    await other.close();

    // Cancelled, not deleted: the booking stays in the list and its room is free again.
    await page.goto(rehearsal);
    expect(await setStatus(page, 'cancelled')).toBe(true);
    await page.goto(list);
    await expect(row).toContainText(messages['bookings.status.cancelled']);
    await fill(page, `M2 Meeting ${run}`, '10:00', '12:00', 'confirmed');
    expect(await save(page)).toBe(true);

    // Leaves the day without a booking that holds the room.
    for (const booking of [page.url(), choir, youth]) {
        await page.goto(booking);
        if (
            !(await page
                .locator('main')
                .getByText(messages['bookings.status.cancelled'])
                .count())
        ) {
            expect(await setStatus(page, 'cancelled')).toBe(true);
        }
    }
});
