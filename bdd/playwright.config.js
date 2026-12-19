import { defineConfig, devices } from '@playwright/test';
import { defineBddConfig } from 'playwright-bdd';

const testDir = defineBddConfig({
    language: 'en',
    features: 'features/**/*.feature',
    steps: 'steps/**/*.js',
});

export default defineConfig({
    testDir,
    timeout: 300_000,
    expect: { timeout: 20_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: process.env.BDD_BASE_URL ?? 'http://127.0.0.1:8000',
        actionTimeout: 20_000,
        navigationTimeout: 240_000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'], channel: 'chromium' },
        },
    ],
});
