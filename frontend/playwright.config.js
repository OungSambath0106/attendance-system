import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
  testDir: 'browser-tests',
  use: { baseURL: 'http://127.0.0.1:5175' },
  webServer: { command: 'node node_modules/vite/bin/vite.js preview --host 127.0.0.1 --port 5175 --strictPort', url: 'http://127.0.0.1:5175', reuseExistingServer: !process.env.CI },
  projects: process.env.PLAYWRIGHT_LOCAL_CHROME ? [{ name: 'local-chrome', use: { ...devices['Desktop Chrome'], channel: 'chrome' } }] : [
    { name: 'chrome-compatible', use: { ...devices['Desktop Chrome'] } },
    { name: 'firefox', use: { ...devices['Desktop Firefox'] } },
    { name: 'safari-compatible', use: { ...devices['Desktop Safari'] } },
  ],
})
