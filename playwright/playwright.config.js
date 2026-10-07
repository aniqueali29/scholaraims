// @ts-check
const { defineConfig, devices } = require('@playwright/test');
const path = require('path');
const dotenv = require('dotenv');

// Load .env.e2e if present
dotenv.config({ path: path.resolve(__dirname, '.env.e2e') });

module.exports = defineConfig({
  testDir: './specs',
  outputDir: './test-results',
  timeout: 45000,
  expect: {
    timeout: 10000
  },
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: 1,
  reporter: [
    ['list'],
    [path.resolve(__dirname, './helpers/custom-reporter.js')],
    ['html', { outputFolder: 'report', open: 'never' }]
  ],
  use: {
    baseURL: (process.env.E2E_BASE_URL || 'http://localhost/scholaraims').replace(/\/?$/, '/'),
    headless: true,
    viewport: { width: 1280, height: 720 },
    ignoreHTTPSErrors: true,
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
