import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const english = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

/** The summaries of the events of an iCalendar text, unfolded. */
function summaries(calendar: string): string[] {
    return calendar
        .replace(/\r?\n[ \t]/g, '')
        .split(/\r?\n/)
        .filter((line) => /^SUMMARY[;:]/.test(line))
        .map((line) => line.slice(line.indexOf(':') + 1))
        .sort();
}

// Milestone M5, "Publish once" (plan/phases.md): an event post appears in public output
// only within its period and with only its published fields; a feed of a list holds the same
// bookings as the list; an export by a user without the permission to see contact data holds none.
// The data is seeded by EndToEndSeeder::milestoneFive.
test('an event post is public only within its period and with its published fields, a feed holds what its list holds, and an export without the permission holds no contact data @M5', async ({
    page,
    browser,
}) => {
    // Public output, read without a session as the parish's website would.
    const areas = (await (
        await page.request.get('/public/v1/areas')
    ).json()) as {
        data: { id: string; name: string }[];
    };
    const area = areas.data.find((entry) => entry.name === 'M5 Website');
    expect(area).toBeDefined();
    const answer = await page.request.get(`/public/v1/areas/${area?.id}/posts`);
    expect(answer.ok()).toBe(true);
    const body = await answer.text();
    const posts = (JSON.parse(body) as { data: Record<string, unknown>[] })
        .data;
    expect(posts.map((post) => post.title)).toEqual(['M5 concert']);
    expect(Object.keys(posts[0]).sort()).toEqual(
        [
            'areas',
            'author',
            'blocks',
            'end',
            'event',
            'id',
            'image',
            'lead',
            'start',
            'title',
            'untrustedHtml',
        ].sort(),
    );
    expect(body).not.toContain('M5 internal remark');
    expect(body).not.toContain('fenja.fuenfer@example.org');
    const event = posts[0].event as { booking: string };
    const booking = await (
        await page.request.get(`/public/v1/bookings/${event.booking}`)
    ).text();
    expect(booking).toContain('M5 concert');
    expect(booking).not.toContain('M5 internal remark');
    expect(booking).not.toContain('fenja.fuenfer@example.org');
    expect(booking).not.toContain('555 05 05');

    // The administrator subscribes to the list; the feed holds the bookings the list shows.
    await signInAsAdministrator(page, english, '', 'e2e-admin-m5');
    await page.goto('/lists');
    await page.getByRole('link', { name: 'M5 events' }).first().click();
    await expect(page).toHaveURL(/\/lists\/\d+/);
    const found = page.locator(
        '[data-test="found-booking"] [data-test="open-booking"]',
    );
    await expect(found).toHaveCount(2);
    const list = page.url().split('?')[0];
    const shown = (await found.allInnerTexts())
        .map((title) => title.trim())
        .sort();
    expect(shown).toEqual(['M5 concert', 'M5 festival']);
    await page.goto(`${list}/feeds`);
    await page
        .locator('[data-test="feed-format"]')
        .selectOption('ical_standard');
    await page.locator('[data-test="subscribe"]').click();
    const address = (
        await page.locator('[data-test="issued-url"]').innerText()
    ).trim();
    const feed = await page.request.get(new URL(address).pathname);
    expect(feed.ok()).toBe(true);
    expect(summaries(await feed.text())).toEqual(shown);

    // A user without the permission to see contact data exports the list: the organizer is named,
    // her address and number are not.
    const context = await browser.newContext({ acceptDownloads: true });
    const user = await context.newPage();
    await user.goto('/login');
    await user.getByLabel(english['common.username']).fill('e2e-m5');
    await user
        .getByLabel(english['common.password'], { exact: true })
        .fill('parishioner-dev');
    await user.getByRole('button', { name: english['signin.submit'] }).click();
    await expect(user).toHaveURL(/\/dashboard$/);
    await user.goto(`${new URL(list).pathname}/export`);
    await user.locator('[data-test="format-csv"]').check();
    const download = user.waitForEvent('download');
    await user.locator('[data-test="export"]').click();
    const file = readFileSync((await (await download).path()) ?? '', 'utf8');
    expect(file).toContain('M5 concert');
    expect(file).toContain('Fünfer');
    expect(file).not.toContain('fenja.fuenfer@example.org');
    expect(file).not.toContain('555 05 05');
    await context.close();
});
