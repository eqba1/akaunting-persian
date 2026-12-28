import { defineConfig, devices } from '@playwright/test';

/**
 * Browser E2E for akaunting-fa. Runs against the isolated docker-compose.e2e.yml
 * stack (Laravel + MySQL + provider mock). Tests share one fixed dataset that
 * global-setup recreates, so they run serially.
 */
export default defineConfig({
    testDir: './specs',
    outputDir: './reports/artifacts',
    timeout: 120_000,
    expect: { timeout: 15_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    forbidOnly: true,
    globalSetup: './support/global-setup.ts',
    reporter: [
        ['list'],
        ['html', { outputFolder: 'reports/html', open: 'never' }],
        ['junit', { outputFile: 'reports/junit.xml' }],
        ['json', { outputFile: 'reports/results.json' }],
    ],
    use: {
        baseURL: process.env.E2E_BASE_URL || 'http://localhost:8010',
        locale: 'fa-IR',
        timezoneId: 'Asia/Tehran',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        video: 'off',
        actionTimeout: 20_000,
        navigationTimeout: 60_000,
    },
    projects: [
        {
            name: 'desktop',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 900 } },
        },
    ],
});
