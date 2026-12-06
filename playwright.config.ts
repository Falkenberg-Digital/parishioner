import { defineConfig, devices } from '@playwright/test';

// Stage 5: the smoke journeys against the running system (`make e2e`). Kept to a handful of tests;
// the pyramid limits end-to-end tests to 5 % of all tests (guardrails, test shape).
export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: 'build/playwright',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: 0,
    timeout: 60_000,
    reporter: [
        ['list'],
        ['junit', { outputFile: 'build/junit/playwright.xml' }],
    ],
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://tenant-a.localhost:8080',
        trace: 'off',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
