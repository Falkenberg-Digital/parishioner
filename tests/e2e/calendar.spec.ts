import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';
import { expectNoAxeViolations } from './axe';
import type { Page } from '@playwright/test';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

/** Opens the display options of a calendar view, unless they are open already. */
async function openOptions(page: Page): Promise<void> {
    const options = page.locator('[data-test="calendar-options"]');
    if ((await options.getAttribute('open')) === null) {
        await page.locator('[data-test="calendar-options-button"]').click();
    }
    await expect(
        page.locator('[data-test="calendar-options-panel"]'),
    ).toBeVisible();
}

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
    // The list selector names the weekly agenda's list; only a fallback is stated beside it.
    await expect(page.locator('[data-test="calendar-list"]')).toHaveValue(
        'all',
    );
    await expect(page.locator('[data-test="calendar-list-shown"]')).toHaveCount(
        0,
    );
    // The Sunday is a labelled region whose bookings are links.
    const sunday = page.locator('section[data-day="2026-12-20"]');
    const concert = sunday.getByRole('link', { name: /E2E Concert/ });
    await expect(concert).toBeVisible();
    await expectNoAxeViolations(page);

    // A change of the colour rule and a move to the next week are written into the address.
    await openOptions(page);
    await expectNoAxeViolations(page);
    await page.locator('[data-test="calendar-colour"]').selectOption('rooms');
    await expect(page).toHaveURL(/colour=rooms/);
    await expect(page.locator('[data-test="calendar-legend"]')).toBeVisible();
    await openOptions(page);
    await page.locator('[data-test="toggle-own"]').click();
    await expect(page).toHaveURL(/own=1/);
    // The larger jumps are in their menu.
    await page.locator('[data-test="calendar-jump-button"]').click();
    await expect(page.locator('[data-test="step-nextYear"]')).toHaveAttribute(
        'href',
        /date=2027-12-20/,
    );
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

test('the month view shows rows of lists or of resources and keeps them in the address @FR-CAL-024 @FR-CAL-026 @FR-CAL-027 @FR-CAL-028 @FR-CAL-029 @FR-CAL-030 @FR-CAL-035 @NFR-A11Y-008', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-calendar-month');
    await page.goto('/calendar/month?date=2026-12-20&list=all');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'December 2026',
    );
    await expect(page.locator('[data-test="month-day"]')).toHaveCount(31);
    const first = page.locator('section[data-test="month-row"][data-row="1"]');
    await expect(
        first.getByRole('link', { name: /E2E Concert/ }),
    ).toBeVisible();
    await expectNoAxeViolations(page);

    // A second row with its own list, hidden and shown again, all in the address.
    await page.locator('[data-test="month-add-row"]').click();
    await expect(page).toHaveURL(/rows=all/);
    await expect(page.locator('section[data-test="month-row"]')).toHaveCount(2);
    await page.locator('[data-test="month-hide-2"]').click();
    await expect(page).toHaveURL(/hidden=2/);
    await expect(page.locator('section[data-test="month-row"]')).toHaveCount(1);
    await page.locator('[data-test="month-hide-1"]').click();
    await expect(page.locator('[data-test="month-none-shown"]')).toHaveText(
        messages['calendar.month.none_shown'],
    );
    await page.locator('[data-test="month-show-1"]').click();
    await expect(page).toHaveURL(/hidden=2&/);
    await page.locator('[data-test="month-show-2"]').click();
    await expect(page).not.toHaveURL(/hidden=/);
    await page.locator('[data-test="month-remove-2"]').click();
    await expect(page).not.toHaveURL(/rows=/);

    // Titles off keep the title as the bar's name; the navigation keeps the state.
    await openOptions(page);
    await page.locator('[data-test="toggle-titles"]').click();
    await expect(page).toHaveURL(/titles=0/);
    await expect(first.locator('[data-test="month-bar-title"]')).toHaveCount(0);
    await expect(
        first.getByRole('link', { name: /E2E Concert/ }),
    ).toBeVisible();
    await page.locator('[data-test="step-next"]').click();
    await expect(page).toHaveURL(
        '/calendar/month?date=2027-01-01&list=all&titles=0',
    );
    await page.locator('[data-test="step-previous"]').click();

    // By resource, the concert stands in the row of its room.
    await openOptions(page);
    await page.locator('[data-test="calendar-by"]').selectOption('resource');
    await expect(page).toHaveURL(/by=resource/);
    await expect(
        page
            .locator('section[data-test="month-row"][data-row^="room:"]')
            .getByRole('link', { name: /E2E Concert/ })
            .first(),
    ).toBeVisible();
    await expectNoAxeViolations(page);
});

test('the day by resource shows a column per room, starts a booking from free time and keeps its group in the address @FR-CAL-049 @FR-CAL-050 @FR-CAL-051 @FR-CAL-054 @FR-CAL-055 @FR-CAL-056 @NFR-A11Y-008', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-calendar-day');
    await page.goto('/calendar/day?date=2026-12-20&list=all');
    const concert = page
        .locator('section[data-test="column"]')
        .getByRole('link', { name: /E2E Concert/ })
        .first();
    await expect(concert).toBeVisible();
    await expectNoAxeViolations(page);

    // Free time starts a new booking with its resource and times filled in.
    await page.locator('a[data-test="free-run"]').first().click();
    await expect(page).toHaveURL(
        /\/bookings\/create\?end=2026-12-20T17%3A00&room=\d+&start=2026-12-20T00%3A00$/,
    );
    await expect(page.locator('#booking-start')).toHaveValue(
        '2026-12-20T00:00',
    );
    await page.goto('/calendar/day?date=2026-12-20&list=all');

    // The group is kept in the address and in the navigation.
    await page
        .locator('[data-test="calendar-group"]')
        .selectOption('equipment');
    await expect(page).toHaveURL(/group=equipment/);
    await expect(page.locator('[data-test="calendar-group"]')).toHaveValue(
        'equipment',
    );
    await page.locator('[data-test="step-next"]').click();
    await expect(page).toHaveURL(/date=2026-12-21&group=equipment/);
    await page.locator('[data-test="step-previous"]').click();
});

test('the year view counts the bookings of each day, shades a heat map and shows the summary of a day @FR-CAL-012 @FR-CAL-013 @FR-CAL-014 @FR-CAL-016 @FR-CAL-020 @FR-CAL-023 @NFR-A11Y-008', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-calendar-year');
    await page.goto('/calendar/year?date=2026-12-20&list=all');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('2026');
    await expect(page.locator('a[data-test="year-day"]')).toHaveCount(365);
    const twentieth = page.locator(
        'a[data-test="year-day"][data-day="2026-12-20"]',
    );
    await expect(twentieth.locator('[data-test="year-count"]')).toBeVisible();
    await expect(twentieth).toHaveAttribute('aria-current', 'date');
    const summary = page.locator('[data-test="year-summary"]');
    await expect(
        summary.getByRole('link', { name: /E2E Concert/ }),
    ).toBeVisible();
    await expectNoAxeViolations(page);

    // The heat map highlights a day from the threshold on, all kept in the address.
    await page.locator('[data-test="calendar-mode"]').selectOption('heat');
    await expect(page).toHaveURL(/mode=heat/);
    await page.locator('[data-test="calendar-threshold-value"]').fill('1');
    await page
        .locator('[data-test="calendar-threshold"] button[type="submit"]')
        .click();
    await expect(page).toHaveURL(/threshold=1/);
    await expect(twentieth).toHaveAttribute('data-heat', 'high');
    await openOptions(page);
    await page.locator('[data-test="toggle-labels"]').click();
    await expect(page).toHaveURL(/labels=1/);
    await expect(
        twentieth.locator('[data-test="year-label"]').first(),
    ).toBeVisible();
    await expectNoAxeViolations(page);

    // A day selects its summary; the navigation keeps the state and the day.
    await page
        .locator('a[data-test="year-day"][data-day="2026-12-21"]')
        .click();
    await expect(page).toHaveURL(/date=2026-12-21/);
    await expect(page.locator('[data-test="year-summary"] h2')).toContainText(
        '21',
    );
    await page.locator('[data-test="step-next"]').click();
    await expect(page).toHaveURL(
        '/calendar/year?date=2027-12-21&labels=1&list=all&mode=heat&threshold=1',
    );
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('2027');
});

test('an administrator gives a booking kind its own colour and the calendar shows it with the day entries in theirs @FR-CAL-011 @FR-CAL-008 @FR-CAL-009 @NFR-A11Y-002', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-colours');
    await page.goto('/admin/colours');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        messages['admin.colours.title'],
    );
    const event = page.locator(
        '[data-test="colour-value"][data-value="event"]',
    );
    await expect(event.locator('[data-slot="value-marker"]')).toHaveAttribute(
        'data-token',
        '1',
    );
    await expectNoAxeViolations(page);

    await page.locator('[data-test="edit-colours"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel(messages['bookings.kind.event']).selectOption('6');
    await expectNoAxeViolations(page);
    await dialog.locator('[data-test="save-colours"]').click();
    await expect(dialog).toBeHidden();
    await expect(event.locator('[data-slot="value-marker"]')).toHaveAttribute(
        'data-token',
        '6',
    );

    // Two kinds in one colour are refused, and the dialog says why.
    await page.locator('[data-test="edit-colours"]').click();
    await dialog.getByLabel(messages['bookings.kind.rental']).selectOption('6');
    await dialog.locator('[data-test="save-colours"]').click();
    await expect(dialog).toContainText(
        messages['admin.colours.problem.same_colour'],
    );
    await dialog
        .getByRole('button', { name: messages['common.cancel'] })
        .click();

    await page
        .locator('[data-test="colours-attribute"]')
        .selectOption('calendar_day');
    await expect(page).toHaveURL(/attribute=calendar_day/);
    await expect(
        page.locator(
            '[data-test="colour-value"][data-value="public_holiday"] [data-slot="value-marker"]',
        ),
    ).toHaveAttribute('data-token', '3');

    await page.goto('/calendar/week?date=2026-12-20&list=all');
    await expect(
        page
            .locator('[data-test="day-legend"] [data-slot="value-marker"]')
            .first(),
    ).toHaveAttribute('data-token', '3');
    await expect(
        page
            .locator('[data-test="calendar-legend"] [data-slot="value-marker"]')
            .first(),
    ).toHaveAttribute('data-token', '6');

    // The colours go back to automatic for the other journeys.
    await page.goto('/admin/colours');
    await page.locator('[data-test="edit-colours"]').click();
    await dialog.getByLabel(messages['bookings.kind.event']).selectOption('0');
    await dialog.locator('[data-test="save-colours"]').click();
    await expect(event.locator('[data-slot="value-marker"]')).toHaveAttribute(
        'data-token',
        '1',
    );
});

test('a calendar view and a list result print without their controls and with what they cover as text @FR-CAL-022 @FR-CAL-019 @NFR-A11Y-012', async ({
    page,
}) => {
    await signInAsAdministrator(page, messages, '', 'e2e-admin-print');
    await page.goto('/calendar/year?date=2026-12-20&list=all');
    const twentieth = page.locator(
        'a[data-test="year-day"][data-day="2026-12-20"]',
    );
    const count = await twentieth
        .locator('[data-test="year-count"]')
        .textContent();
    await page.emulateMedia({ media: 'print' });

    // The year on paper: the same days and counts, the legend, what it covers, and no control.
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('2026');
    await expect(page.locator('[data-test="print-scope"]')).toHaveText(
        `List ${messages['calendar.list.all']}, ${messages['calendar.parish.all']}`,
    );
    await expect(page.locator('a[data-test="year-day"]')).toHaveCount(365);
    await expect(twentieth.locator('[data-test="year-count"]')).toHaveText(
        count ?? '',
    );
    await expect(page.locator('[data-test="calendar-legend"]')).toBeVisible();
    await expect(page.locator('[data-test="calendar-legend"] h2')).toHaveText(
        messages['calendar.year.legend'],
    );
    for (const control of ['button', 'select', 'input', '[role="switch"]']) {
        await expect(page.locator(`main ${control}:visible`)).toHaveCount(0);
    }
    await expect(page.locator('[data-slot="sidebar"]')).toBeHidden();

    // A week on paper names its bookings and their state as text.
    await page.goto('/calendar/week?date=2026-12-20&list=all');
    const concert = page
        .locator('a[data-booking]')
        .filter({ hasText: 'E2E Concert' })
        .first();
    // Other journeys change its state, so any state will do, as long as it is said in words.
    await expect(concert).toContainText(
        new RegExp(
            ['planned', 'confirmed', 'cancelled']
                .map((state) => messages[`bookings.status.${state}`])
                .join('|'),
        ),
    );
    await expect(page.locator('[data-test="print-scope"]')).toBeVisible();
    await expect(page.locator('[data-test="calendar-controls"]')).toBeHidden();

    // A list result on paper: every column with its heading, and no filter or paging controls.
    await page.goto('/lists/1?past=1');
    const headings = page.locator('[data-test="result-column"]');
    await expect(headings.first()).toBeVisible();
    await expect(page.locator('thead')).toHaveCSS(
        'display',
        'table-header-group',
    );
    await expect(page.locator('[data-test="result-filter"]')).toBeHidden();
    await expect(page.locator('[data-test="page-size"]')).toBeHidden();
    await expect(page.locator('[data-test="export-unavailable"]')).toBeHidden();
    await expect(
        page.locator('[data-test="found-booking"]').first(),
    ).toBeVisible();
});
