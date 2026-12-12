// Browser tests: npm run test:browser. They start their own copy of the site (scripts/e2e-server.sh)
// with fresh sample data in database/e2e.sqlite, so they never touch a real database.
import { defineConfig, devices } from '@playwright/test';

const port = process.env.E2E_PORT || '8123';

export default defineConfig({
    testDir: 'tests/Browser',
    fullyParallel: false,
    workers: 1, // one shared SQLite database
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    timeout: 60_000,
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'off',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'setup', testMatch: /auth\.setup\.js/ },
        { name: 'desktop', dependencies: ['setup'], testIgnore: /auth\.setup\.js/, use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 900 } } },
        { name: 'phone', dependencies: ['setup'], testIgnore: /auth\.setup\.js/, use: { ...devices['Pixel 7'] } },
    ],
    webServer: {
        command: 'bash scripts/e2e-server.sh',
        url: `http://127.0.0.1:${port}/up`,
        // The whole-day rehearsal has a dozen screens saving at once: one worker queues them, so SQLite never clashes.
        env: { E2E_PORT: port, PHP_CLI_SERVER_WORKERS: process.env.REHEARSAL ? '1' : '4' },
        reuseExistingServer: false,
        timeout: 180_000,
    },
});
