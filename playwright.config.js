'use strict';
/**
 * The bounded browser runner.
 *
 * The suite never touches the installed site: it serves a page that was
 * rendered offline into an owned temporary directory, so a failure can only be
 * the page's own fault and never the site's.
 */
const { defineConfig, devices } = require('@playwright/test');

const PORT = Number(process.env.OMNIDRAGON_E2E_PORT || 8731);

module.exports = defineConfig({
  testDir: './dev/tests/e2e',
  testMatch: '**/*.spec.js',
  timeout: 30000,
  expect: { timeout: 5000 },
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: 'dev/tests/e2e/.report' }]] : [['list']],
  use: {
    baseURL: `http://127.0.0.1:${PORT}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'off',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
  webServer: {
    command: `node dev/tests/e2e/serve-fixture.js ${PORT}`,
    url: `http://127.0.0.1:${PORT}/health`,
    reuseExistingServer: !process.env.CI,
    timeout: 60000,
    stdout: 'ignore',
    stderr: 'pipe',
  },
});
