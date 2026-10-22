import { defineConfig, devices } from '@playwright/test';
import * as dotenv from 'dotenv';

// Load environment variables
dotenv.config();

/**
 * Playwright Configuration for DairyPro E2E Testing
 *
 * See https://playwright.dev/docs/test-configuration
 */

/* CI is a boolean-ish env string: dotenv sets CI=false, and "false" is
   truthy in JS, so compare against the literal string instead. */
const isCI = process.env.CI === 'true';

export default defineConfig({
  testDir: './tests',

  // The legacy suites are superseded by S01-S10 (see README) and share the
  // same owner phone numbers, which collide under parallel execution. Exclude
  // them from the default run so `npx playwright test` only runs current specs.
  testIgnore: [
    '**/portal-setup.spec.ts',
    '**/business-owner-1-workflow.spec.ts',
    '**/business-owner-2-workflow.spec.ts',
    '**/business-owner-1-branch-2-workflow.spec.ts',
    '**/business-owner-2-branch-2-workflow.spec.ts',
  ],

  /* Maximum time one test can run for */
  /* Increased for business owner workflows with multiple operations */
  timeout: 20 * 60 * 1000, // 20 minutes

  /* Run tests in files in parallel */
  /* `fullyParallel: false` is required for this suite: many tests share
     credentials (business owners, staff users) and must observe state
     created by earlier tests in file order. Combined with `workers: 1`
     this yields a fully sequential run, which is what the login throttle
     (5/min per IP) requires. */
  fullyParallel: false,

  /* Fail the build on CI if you accidentally left test.only in the source code */
  forbidOnly: isCI,

  /* Retry on CI only */
  retries: isCI ? 2 : 0,

  /* Configure workers for parallel execution */
  /* Sequential run is required: the backend enforces `throttle:5,1` on POST
     /auth/login (5 logins per minute per client IP) and every test logs in.
     Parallel workers share a module-scoped `paceLogin` counter in fixtures,
     so concurrency causes cascading 429s and waitForURL timeouts. */
  workers: 1,
  
  /* Reporter to use */
  reporter: [
    ['html', { outputFolder: 'playwright-report' }],
    ['json', { outputFile: 'test-results/results.json' }],
    ['junit', { outputFile: 'test-results/junit.xml' }],
    ['list']
  ],
  
  /* Shared settings for all the projects below */
  use: {
    /* Base URL to use in actions like `await page.goto('/')` */
    baseURL: process.env.BASE_URL || 'http://localhost:3000',
    
    /* API URL */
    extraHTTPHeaders: {
      'Accept': 'application/json',
    },
    
    /* Collect trace when retrying the failed test */
    trace: 'on-first-retry',
    
    /* Screenshot on failure */
    screenshot: 'only-on-failure',
    
    /* Video on failure */
    video: 'retain-on-failure',
    
    /* Viewport */
    viewport: { width: 1280, height: 720 },
  },

  /* Configure projects for major browsers */
  projects: [
    {
      name: 'chromium',
      use: { 
        ...devices['Desktop Chrome'],
        launchOptions: {
          args: ['--start-maximized']
        }
      },
    },

    // Disabled other browsers - run only Chromium for now
    // {
    //   name: 'firefox',
    //   use: { ...devices['Desktop Firefox'] },
    // },

    // {
    //   name: 'webkit',
    //   use: { ...devices['Desktop Safari'] },
    // },

    // /* Test against mobile viewports */
    // {
    //   name: 'Mobile Chrome',
    //   use: { ...devices['Pixel 5'] },
    // },
    // {
    //   name: 'Mobile Safari',
    //   use: { ...devices['iPhone 12'] },
    // },

    // /* API Testing */
    // {
    //   name: 'api',
    //   testMatch: /.*\.api\.spec\.ts/,
    //   use: {
    //     baseURL: process.env.API_URL || 'http://localhost:8000/api/v1',
    //   },
    // },
  ],

  /* Run your local dev server before starting the tests */
  // Commented out auto-start - start services manually instead:
  // Terminal 1: cd backend && php artisan serve
  // Terminal 2: cd frontend && npm run dev
  // webServer: [
  //   {
  //     command: 'cd ../frontend && npm run dev',
  //     url: 'http://localhost:3000',
  //     reuseExistingServer: !process.env.CI,
  //     timeout: 120 * 1000,
  //     env: {
  //       VITE_API_URL: 'http://localhost:8000/api/v1'
  //     }
  //   },
  //   {
  //     command: 'cd ../backend && php artisan serve',
  //     url: 'http://localhost:8000',
  //     reuseExistingServer: !process.env.CI,
  //     timeout: 120 * 1000,
  //   }
  // ],
});
