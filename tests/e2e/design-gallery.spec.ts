import { expect, test } from '@playwright/test';
import { expectNoAxeViolations } from './axe';

// U4 and U6: every ui component in light and dark passes axe, colour contrast included.
test('the design gallery passes axe in light and dark @NFR-MNT-005', async ({
    page,
}) => {
    await page.goto('/dev/design-gallery');

    await expect(page.locator('[data-theme="light"]')).toBeVisible();
    await expect(page.locator('[data-theme="dark"]')).toBeVisible();
    await expectNoAxeViolations(page);
});

// ADR-0029: the logo takes its colours from the theme's tokens, and the favicon is the same logo.
test('the logo is recoloured by the theme @NFR-A11Y-009', async ({ page }) => {
    await page.goto('/dev/design-gallery');

    const roof = (theme: string) =>
        page
            .locator(
                `[data-theme="${theme}"] svg[data-slot="logo"] polygon.fill-logo-roof`,
            )
            .first()
            .evaluate((element) => getComputedStyle(element).fill);
    const light = await roof('light');
    const dark = await roof('dark');

    expect(light).not.toBe('');
    expect(light).not.toBe(dark);
});

test('the favicon follows the system theme @NFR-A11Y-009', async ({
    request,
}) => {
    const response = await request.get('/favicon.svg');

    expect(response.ok()).toBe(true);
    expect(await response.text()).toContain('prefers-color-scheme:dark');
});
