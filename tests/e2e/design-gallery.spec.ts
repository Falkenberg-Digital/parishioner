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
