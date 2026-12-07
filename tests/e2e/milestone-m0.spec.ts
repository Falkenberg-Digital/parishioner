import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";
import { expectNoAxeViolations } from "./axe";

const catalogue = (locale: string): Record<string, string> =>
    JSON.parse(readFileSync(`lang/${locale}.json`, "utf8")) as Record<
        string,
        string
    >;

// Milestone M0, the walking skeleton (plan, phase 0): the sign-in page, headed with the tenant's name (ADR-0091), renders through
// the design system in all four shipped locales with no axe violation. `make gate PHASE=0` needs
// this test to pass.
test("the sign-in page renders through the design system in every shipped locale @M0 @NFR-I18N-017", async ({
    browser,
}) => {
    for (const [acceptLanguage, lang, file] of [
        ["en", "en", "en"],
        ["de-CH", "de", "de_CH"],
        ["fr-CH", "fr", "fr"],
        ["it-CH", "it", "it"],
    ] as const) {
        const context = await browser.newContext({ locale: acceptLanguage });
        const page = await context.newPage();
        const messages = catalogue(file);

        await page.goto("/login");
        await expect(page.locator("html")).toHaveAttribute("lang", lang);
        await expect(
            page.getByRole("heading", {
                name: messages["signin.title_tenant"].replace(
                    ":tenant",
                    "tenant-a",
                ),
            }),
        ).toBeVisible();
        const submit = page.getByRole("button", {
            name: messages["signin.submit"],
        });
        await expect(submit).toHaveAttribute("data-slot", "button");
        await expect(
            page.getByLabel(messages["common.username"]),
        ).toHaveAttribute("data-slot", "input");
        await expectNoAxeViolations(page);
        await context.close();
    }
});
