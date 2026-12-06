import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { expectNoAxeViolations } from './axe';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

// A link that names no open invitation explains itself and offers no form (ADR-0037 item 4).
test('an invitation link that is not valid opens no form @FR-USR-030', async ({
    browser,
}) => {
    const context = await browser.newContext({ locale: 'en' });
    const page = await context.newPage();

    await page.goto('/invitation/not-a-valid-token');

    await expect(page.getByRole('alert')).toContainText(
        messages['invitation.invalid_title'],
    );
    await expect(page.getByLabel(messages['common.username'])).toHaveCount(0);
    await expectNoAxeViolations(page);
    await context.close();
});
