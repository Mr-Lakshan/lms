// Phase 15: browser and mobile tests (Playwright). See tests/Browser/README.md.
// Run against a TEST copy of the site with the sample school from BrowserTestSeeder.
import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.LMS_URL || 'http://127.0.0.1:8010';
// Use an installed Chrome instead of Playwright's own browser: PW_CHROME=/path/to/chrome
const launchOptions = process.env.PW_CHROME ? { executablePath: process.env.PW_CHROME, args: ['--no-sandbox'] } : {};

export default defineConfig({
    testDir: './tests/Browser',
    outputDir: './tests/Browser/test-results',
    timeout: 60_000,
    expect: { timeout: 10_000 },
    fullyParallel: false,
    workers: 1, // the tests share one test database
    retries: process.env.CI ? 1 : 0,
    reporter: [['list'], ['html', { outputFolder: './tests/Browser/report', open: 'never' }]],
    use: {
        baseURL,
        launchOptions,
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        locale: 'en-GB',
    },
    projects: [
        { name: 'setup', testMatch: /auth\.setup\.js/, use: { ...devices['Desktop Chrome'] } },
        { name: 'desktop', dependencies: ['setup'], use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 800 } } },
        { name: 'tablet', dependencies: ['setup'], testMatch: /pages\.spec\.js/, use: { ...devices['Desktop Chrome'], viewport: { width: 820, height: 1180 }, isMobile: true, hasTouch: true } },
        { name: 'phone', dependencies: ['setup'], use: { ...devices['Pixel 5'] } },
        { name: 'small-phone', dependencies: ['setup'], testMatch: /pages\.spec\.js/, use: { ...devices['Pixel 5'], viewport: { width: 320, height: 640 } } },
    ],
});
