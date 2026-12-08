import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signInAsAdministrator } from './administrator';

const english = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;
const german = JSON.parse(readFileSync('lang/de.json', 'utf8')) as Record<
    string,
    string
>;

/** The text of a message without its placeholders, up to the first one. */
function before(text: string): string {
    return text.split(':')[0].trim();
}

// Milestone M4, "Somebody is told" (plan/phases.md): a person card shows different fields to two
// viewers with different rights; an absence in a staff group appears in the week view; changing a
// booking a user is involved in produces a change notice in that user's inbox, in that user's
// language, containing only what that user may see. The digest of the same notice is proven by
// the database test of the digest (ChangeNoticesTest), since the browser cannot read a mail.
test('a person card differs by viewer, an absence shows in the week view, and a changed booking reaches the inbox of who is involved, in their language and with only what they may see @M4', async ({
    page,
    browser,
}) => {
    const run = Date.now().toString(36);
    await signInAsAdministrator(page, english, '', 'e2e-admin-m4');

    // The administrator, who may read contact data, sees the person's address on the card.
    await page.goto('/people');
    await page.locator('#narrow-name').fill('Viermeier');
    await page.locator('#narrow-name').press('Enter');
    await page
        .getByRole('link', { name: /Viermeier/ })
        .first()
        .click();
    await expect(page.locator('[data-test="person-card"]')).toBeVisible();
    const card = page.url();
    await expect(page.locator('[data-test="person-contact"]')).toContainText(
        'mira.viermeier@example.org',
    );

    // The absence of the staff group shows in the week view of its days.
    await page.goto('/calendar/week?date=2030-06-04');
    await expect(page.locator('[data-test="absences"]')).toContainText(
        'Viermeier',
    );

    // The administrator changes the booking the user contributes to, with an internal remark.
    await page.goto('/search?q=M4%20rehearsal');
    await page
        .getByRole('link', { name: /M4 rehearsal/ })
        .first()
        .click();
    await page.locator('[data-test="edit-booking"]').click();
    await page.locator('#booking-title').fill(`M4 rehearsal ${run}`);
    await page.locator('#booking-internal_remarks').fill(`Internal ${run}`);
    await page.locator('[data-test="save-booking"]').click();
    await expect(page.locator('[data-test="edit-booking"]')).toBeVisible();

    // The user, who speaks German and holds no permission, finds the notice in the inbox.
    const context = await browser.newContext();
    const user = await context.newPage();
    await user.goto('/login');
    await user.getByLabel(english['common.username']).fill('e2e-m4');
    await user
        .getByLabel(english['common.password'], { exact: true })
        .fill('parishioner-dev');
    await user.getByRole('button', { name: english['signin.submit'] }).click();
    await expect(user).toHaveURL(/\/dashboard$/);
    await user.goto('/inbox');
    const notice = user
        .locator('[data-test="notice-group"]')
        .filter({ hasText: `M4 rehearsal ${run}` });
    await expect(notice).toBeVisible();
    await expect(notice.locator('[data-test="notice"]').first()).toContainText(
        before(german['notices.change_by.changed']),
    );
    await expect(
        notice.locator('[data-test="notice-state"]').first(),
    ).toHaveText(german['notices.unread']);
    await notice.locator('[data-test="notice"] a').first().click();
    await expect(user.locator('[data-test="notice-lines"]')).toContainText(
        `M4 rehearsal ${run}`,
    );
    await expect(user.locator('main')).not.toContainText(`Internal ${run}`);

    // The same card shows the user no contact data.
    await user.goto(card);
    await expect(user.locator('[data-test="person-card"]')).toBeVisible();
    await expect(user.locator('[data-test="person-contact"]')).toHaveCount(0);
    await context.close();
});
