import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

// The pages run under the content security policy without a single refusal (ADR-0040 item 1).
test('the signed-in pages run under the content security policy @NFR-SEC-024', async ({
    page,
}) => {
    const refusals: string[] = [];
    page.on('console', (message) => {
        if (/Content Security Policy|Refused to/i.test(message.text())) {
            refusals.push(message.text());
        }
    });
    await page.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
            console.error(
                `Refused to load ${event.blockedURI} (${event.violatedDirective})`,
            );
        });
    });

    const login = await page.goto('/login');
    expect(login?.headers()['content-security-policy']).toContain(
        "script-src 'self'",
    );
    expect(login?.headers()['x-request-id']).toMatch(/^[0-9a-f]{32}$/);
    await page.getByLabel(messages['common.username']).fill('e2e-headers');
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);

    await page.goto('/settings/profile');
    await page.locator('[data-test="update-language-button"]').click();
    await expect(page.getByText(messages['profile.updated'])).toBeVisible();
    await page.goto('/settings/sessions');
    await page.goto('/settings/appearance');
    await page.goto('/no/such/page');
    await expect(page.getByText(messages['errors.404.title'])).toBeVisible();

    expect(refusals).toEqual([]);
});
