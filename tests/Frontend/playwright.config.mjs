import { defineConfig, devices } from '@playwright/test';

const { CONTACT_E2E_PROJECT, CONTACT_E2E_PORT } = process.env;
if (!/^contact-ui-e2e-\d+-\d+$/.test(CONTACT_E2E_PROJECT ?? '')
    || !/^[1-9]\d{3,4}$/.test(CONTACT_E2E_PORT ?? '') || Number(CONTACT_E2E_PORT) > 65535) {
    throw new Error('Start the isolated Compose project with npm run test:e2e.');
}

const mobileViewport = { width: 390, height: 844 };

export default defineConfig({
    testDir: './e2e',
    workers: 1,
    retries: 0,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: `http://127.0.0.1:${CONTACT_E2E_PORT}`,
        locale: 'es-UY',
        reducedMotion: 'reduce',
        viewport: { width: 1440, height: 900 },
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'chromium', use: { browserName: 'chromium' } },
        { name: 'firefox', use: { browserName: 'firefox' } },
        { name: 'webkit', use: { browserName: 'webkit' } },
        { name: 'chromium-mobile', use: { ...devices['Pixel 7'], viewport: mobileViewport } },
        { name: 'firefox-mobile', use: { browserName: 'firefox', viewport: mobileViewport } },
        { name: 'webkit-mobile', use: { ...devices['iPhone 13'], viewport: mobileViewport } },
    ],
});
