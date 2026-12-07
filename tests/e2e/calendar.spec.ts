import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';
import { expectNoAxeViolations } from './axe';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

test('the week view shows a week, keeps its state in the address and opens a booking @FR-CAL-003 @FR-CAL-036 @FR-CAL-057 @FR-LST-023 @NFR-A11Y-008', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-calendar');

    // The weekly agenda decides what the view shows when the address names no list.
    await page.goto('/settings/weekly-agenda');
    await page.locator('[data-test="agenda-all"]').check();
    await expectNoAxeViolations(page);
    await page.locator('[data-test="save-agenda"]').click();
    await expect(
        page.getByText(messages['calendar.agenda.saved']),
    ).toBeVisible();

    await page.goto('/calendar/week?date=2026-12-20');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        messages['calendar.week.title'].replace(':week', '51'),
    );
    await expect(
        page.locator('[data-test="calendar-list-shown"]'),
    ).toContainText(
        messages['calendar.list.reason.agenda'].replace(
            ':name',
            messages['calendar.list.all'],
        ),
    );
    // The Sunday is a labelled region whose bookings are links.
    const sunday = page.locator('section[data-day="2026-12-20"]');
    const concert = sunday.getByRole('link', { name: /E2E Concert/ });
    await expect(concert).toBeVisible();
    await expectNoAxeViolations(page);

    // A change of the colour rule and a move to the next week are written into the address.
    await page.locator('[data-test="calendar-colour"]').selectOption('rooms');
    await expect(page).toHaveURL(/colour=rooms/);
    await expect(page.locator('[data-test="calendar-legend"]')).toBeVisible();
    await page.locator('[data-test="toggle-own"]').click();
    await expect(page).toHaveURL(/own=1/);
    await page.locator('[data-test="step-previous"]').click();
    await expect(page).toHaveURL(/date=2026-12-13/);
    await page.locator('[data-test="step-next"]').click();
    await expect(page).toHaveURL(/date=2026-12-20/);
    const address = page.url();

    // The booking opens at its own address; going back returns to the same state.
    await page
        .locator('section[data-day="2026-12-20"]')
        .getByRole('link', { name: /E2E Concert/ })
        .click();
    await expect(page).toHaveURL(/\/bookings\/\d+$/);
    await page.goBack();
    await expect(page).toHaveURL(address);

    // The other toggles, and a day on which the clocks go forward, meet the rules too.
    await page.goto(
        '/calendar/week?date=2026-03-29&list=all&split=0&approvals=1&cancelled=1',
    );
    await expect(page.locator('[data-test="skipped-hour"]')).toHaveCount(1);
    await expectNoAxeViolations(page);
});

test('a copied calendar address shows the same view in another session @FR-CAL-003 @FR-CAL-059', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-calendar-copy');
    await page.goto(
        '/calendar/week?colour=rooms&date=2026-12-20&list=all&own=1',
    );
    await expect(page.locator('[data-test="calendar-colour"]')).toHaveValue(
        'rooms',
    );
    await expect(page.locator('[data-test="calendar-list"]')).toHaveValue(
        'all',
    );
    await expect(page.locator('[data-test="toggle-own"]')).toHaveAttribute(
        'aria-checked',
        'true',
    );
    await expect(
        page
            .locator('section[data-day="2026-12-20"]')
            .getByRole('link', { name: /E2E Concert/ }),
    ).toBeVisible();
    // The navigation keeps the state in its links.
    await expect(page.locator('[data-test="step-next"]')).toHaveAttribute(
        'href',
        '/calendar/week?colour=rooms&date=2026-12-27&list=all&own=1',
    );
});
