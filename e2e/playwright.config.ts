import { defineConfig, devices } from '@playwright/test'

// noinspection JSUnusedGlobalSymbols
const multipleBrowserTests = ['0-snapshot-tests/**/*', '5-cross-browser-tests/**/*']
const defaultUseSettings = {
  viewport: {
    width: 1920,
    height: 1080,
  },
}

export default defineConfig({
  testDir: './tests',
  timeout: 120000,
  expect: {
    timeout: 15000,
    toHaveScreenshot: {
      maxDiffPixelRatio: 0.4,
      maxDiffPixels: 100,
      threshold: 0.4,
    },
  },
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: process.env.CI ? undefined : 4,
  reporter: process.env.CI ? 'blob' : [['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:3000',
    trace: 'retain-on-failure',
    video: 'off',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        ...defaultUseSettings,
      },
      testMatch: multipleBrowserTests,
    },
    {
      name: 'firefox',
      use: {
        ...devices['Desktop Firefox'],
        ...defaultUseSettings,
      },
      testMatch: multipleBrowserTests,
    },
    {
      name: 'webkit',
      use: {
        ...devices['Desktop Safari'],
        ...defaultUseSettings,
      },
      testMatch: multipleBrowserTests,
    },
    {
      name: 'behavior-tests',
      use: {
        ...devices['Desktop Chrome'],
        ...defaultUseSettings,
      },
      testMatch: ['9-behavior-tests/**/*'],
      fullyParallel: false,
      workers: 1,
    },
  ],
})
