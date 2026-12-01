import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    timeout: 60_000,
    expect: {
        timeout: 10_000,
    },
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8000',
        viewport: { width: 1440, height: 900 },
        screenshot: {
            mode: 'only-on-failure',
            fullPage: true,
        },
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
    ],
    webServer: {
        command: 'php -d extension_dir=ext -d extension=pdo_sqlite -d extension=sqlite3 -d extension=gd -d max_execution_time=180 -S 127.0.0.1:8000 -t public vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        url: 'http://127.0.0.1:8000/robots.txt',
        reuseExistingServer: true,
        timeout: 30_000,
    },
});
