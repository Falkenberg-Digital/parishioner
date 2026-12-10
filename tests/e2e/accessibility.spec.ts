import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { expectNoAxeViolations } from './axe';
import { signInAsAdministrator } from './administrator';

const messages = JSON.parse(readFileSync('lang/en.json', 'utf8')) as Record<
    string,
    string
>;

// Every signed-in page an administrator can open; a new page joins this list (ADR-0041 item 7).
const PAGES = [
    '/dashboard',
    '/settings/profile',
    '/settings/security',
    '/settings/sessions',
    '/settings/tokens',
    '/settings/appearance',
    '/resources',
    '/bookings',
    '/bookings/create',
    '/bookings/1',
    '/bookings/1/edit',
    '/search',
    '/search?q=a',
    '/search?q=a&kind=bookings',
    '/search/advanced',
    '/search/advanced?c[0][a]=title&c[0][o]=is_not_empty&c[1][a]=start&c[1][o]=between&c[1][v][0]=today-9000&c[1][v][1]=today%2B9000',
    '/lists',
    '/admin/personal-pages',
    '/settings/personal-page',
    '/lists/1',
    '/lists/1?past=1&sort=-title&q=a',
    '/lists/1?past=1&sep=week,month&stat=start',
    '/lists/create?c[0][a]=title&c[0][o]=is_not_empty&c[1][a]=topic&c[1][o]=is_not_empty&c[1][l]=prioritised_or',
    '/admin/catalogs',
    '/admin/accounts',
    '/admin/invitations/create',
    '/admin/audit',
    '/admin/parishes',
    '/admin/settings',
    '/admin/print-channels',
    '/people',
    '/people?view=grouped&open=1,2',
    '/people/1',
    '/people/create',
    '/people/1/edit',
    '/settings/contact',
    '/admin/person-groups',
    '/admin/staff-groups',
    '/absences',
    '/absences?view=year',
    '/absences/create',
    '/absences/1/edit',
    '/inbox',
    '/settings/notices',
    '/settings/start-page',
    '/release-notes',
    '/release-notes/notices',
];

const INTERACTIVE =
    'a[href], button, input:not([type="hidden"]), select, textarea, [role="menuitem"], [role="menuitemradio"], [tabindex]:not([tabindex="-1"])';

async function signIn(page: Page): Promise<void> {
    await signInAsAdministrator(page, messages);
}

/** Interactive elements that are visible and smaller than the size, measured on their label when they have one. */
async function smallTargets(page: Page, size: number): Promise<string[]> {
    return page.locator(INTERACTIVE).evaluateAll(
        (elements, minimum) =>
            elements.flatMap((element) => {
                const target = element.closest('label') ?? element;
                const box = target.getBoundingClientRect();
                const style = getComputedStyle(element);
                const hidden =
                    box.width === 0 ||
                    style.visibility === 'hidden' ||
                    element.closest('.sr-only') !== null ||
                    element.classList.contains('sr-only');
                if (hidden || (box.width >= minimum && box.height >= minimum)) {
                    return [];
                }

                return [
                    `${element.tagName.toLowerCase()} "${(element.textContent ?? '').trim().slice(0, 30)}" ${Math.round(box.width)}x${Math.round(box.height)}`,
                ];
            }),
        size,
    );
}

/** Animations and transitions that still take time; none may under reduced motion. */
async function movement(page: Page): Promise<string[]> {
    return page.evaluate(() =>
        document.getAnimations().flatMap((animation) => {
            const timing = animation.effect?.getComputedTiming();
            const duration = Number(timing?.duration ?? 0);
            if (animation.playState === 'finished' || duration <= 1) {
                return [];
            }
            const target = (animation.effect as KeyframeEffect | null)?.target;

            return [
                `${animation.constructor.name} ${duration}ms on ${target?.tagName ?? '?'}.${target?.className ?? ''}`,
            ];
        }),
    );
}

async function checkStructure(page: Page, path: string): Promise<void> {
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('h1'), path).toHaveCount(1);
    await expect(page.locator('header').first()).toBeVisible();
    await expect(page.locator('nav').first()).toBeAttached();
    await expect(page.locator('main#content')).toHaveCount(1);
    const identity = page.locator('[data-test="tenant-identity"]');
    await expect(identity).toContainText('tenant-a');
    await expect(identity).toContainText(messages['shell.all_parishes']);
}

async function checkSkipLinkAndFocus(page: Page, path: string): Promise<void> {
    await page.locator('body').focus();
    await page.keyboard.press('Tab');
    const skip = page.locator('[data-test="skip-link"]');
    await expect(skip, path).toBeFocused();
    await expect(skip).toBeInViewport();
    await page.keyboard.press('Enter');
    await expect(page.locator('main#content')).toBeFocused();
    // The next stop after the main region shows the focus ring.
    await page.keyboard.press('Tab');
    const ring = await page.evaluate(() => {
        const style = getComputedStyle(document.activeElement as Element);

        return {
            style: style.outlineStyle,
            width: parseFloat(style.outlineWidth),
        };
    });
    expect(ring.style, path).not.toBe('none');
    expect(ring.width, path).toBeGreaterThanOrEqual(2);
}

/** Checks each page against the rules of the shell, in both themes and at 400 % zoom. */
async function checkPages(page: Page, pages: string[]): Promise<void> {
    for (const path of pages) {
        await test.step(path, async () => {
            await page.setViewportSize({ width: 1280, height: 720 });
            await page.goto(path);
            if (page.url().includes('confirm-password')) {
                await page
                    .getByLabel(messages['common.password'], { exact: true })
                    .fill('parishioner-dev');
                await page
                    .getByRole('button', {
                        name: messages['password_confirm.submit'],
                    })
                    .click();
                await expect(page).toHaveURL(new RegExp(`${path}$`));
            }
            await checkStructure(page, path);
            await checkSkipLinkAndFocus(page, path);
            expect(await smallTargets(page, 24), path).toEqual([]);
            for (const colorScheme of ['light', 'dark'] as const) {
                await page.emulateMedia({ colorScheme });
                // The theme follows the system once its listener has run.
                const dark = expect(page.locator('html'));
                await (colorScheme === 'dark'
                    ? dark.toHaveClass(/\bdark\b/)
                    : dark.not.toHaveClass(/\bdark\b/));
                await expectNoAxeViolations(page);
            }
            await page.emulateMedia({ colorScheme: 'light' });

            // 1280 CSS pixels at 400 % zoom: one column without scrolling sideways.
            await page.setViewportSize({ width: 320, height: 720 });
            const overflow = await page.evaluate(
                () =>
                    document.documentElement.scrollWidth -
                    document.documentElement.clientWidth,
            );
            expect(overflow, path).toBeLessThanOrEqual(0);
        });
    }
}

const TAGS =
    '@NFR-A11Y-004 @NFR-A11Y-005 @NFR-A11Y-010 @NFR-A11Y-011 @NFR-A11Y-015 @NFR-A11Y-016 @NFR-TEN-012';
// The pages are checked in four parts, each signed in with an administrator of its own, so that
// each test stays within the time of one end-to-end test. The pages are dealt out in turn, so the
// slow ones that stand together in the list (search, lists) fall into different parts.
const PARTS = 4;
function part(index: number): string[] {
    return PAGES.filter((_, at) => at % PARTS === index);
}

test(`every signed-in page meets the rules of the shell, first part ${TAGS}`, async ({
    page,
}) => {
    // Colours are measured at rest, not halfway through a transition.
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signIn(page);
    await page.goto('/admin/accounts');
    // The seeded administrator's own detail page: every environment has it.
    const account = await page
        .getByRole('link', { name: 'E2E Administrator' })
        .getAttribute('href');
    await checkPages(page, [
        ...part(0),
        new URL(account ?? '', page.url()).pathname,
    ]);
});

test(`every signed-in page meets the rules of the shell, second part ${TAGS}`, async ({
    page,
}) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signInAsAdministrator(page, messages, '', 'e2e-admin-shell');
    await checkPages(page, part(1));
});

test(`every signed-in page meets the rules of the shell, third part ${TAGS}`, async ({
    page,
}) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signInAsAdministrator(page, messages, '', 'e2e-admin-shell-third');
    await checkPages(page, part(2));
});

test(`every signed-in page meets the rules of the shell, fourth part ${TAGS}`, async ({
    page,
}) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signInAsAdministrator(page, messages, '', 'e2e-admin-shell-fourth');
    await checkPages(page, part(3));
});

test('menus and the main menu take focus and give it back, without motion when asked @NFR-A11Y-004 @NFR-A11Y-006 @NFR-A11Y-011 @NFR-A11Y-013 @NFR-I18N-001', async ({
    page,
}) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/login');
    await page.getByLabel(messages['common.username']).fill('e2e-dialogs');
    await page
        .getByLabel(messages['common.password'], { exact: true })
        .fill('parishioner-dev');
    await page.getByRole('button', { name: messages['signin.submit'] }).click();
    await expect(page).toHaveURL(/\/dashboard$/);

    // The account menu, from the keyboard.
    const account = page.locator('[data-test="sidebar-menu-button"]');
    await account.focus();
    await page.keyboard.press('Enter');
    const menu = page.getByRole('menu');
    await expect(menu).toBeVisible();
    await expect(page.getByRole('menuitem').first()).toBeFocused();
    expect(await movement(page)).toEqual([]);
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(account).toBeFocused();

    // The language, from the same menu; the page comes back in the chosen language.
    await account.click();
    await page.getByRole('menuitemradio', { name: 'Deutsch' }).click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'de');
    await account.click();
    await page.getByRole('menuitemradio', { name: 'English' }).click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');

    // On a phone the main menu is a sheet: its trigger is large, focus goes in and comes back.
    await page.setViewportSize({ width: 390, height: 844 });
    const trigger = page.locator('[data-sidebar="trigger"]');
    const box = await trigger.boundingBox();
    expect(box?.width).toBeGreaterThanOrEqual(44);
    expect(box?.height).toBeGreaterThanOrEqual(44);
    await trigger.focus();
    await page.keyboard.press('Enter');
    const sheet = page.getByRole('dialog', { name: messages['nav.menu'] });
    await expect(sheet).toBeVisible();
    await expect
        .poll(() =>
            sheet.evaluate((element) =>
                element.contains(document.activeElement),
            ),
        )
        .toBe(true);
    expect(await movement(page)).toEqual([]);
    await page.keyboard.press('Escape');
    await expect(sheet).toBeHidden();
    await expect(trigger).toBeFocused();
});
