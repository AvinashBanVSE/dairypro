import { Page } from '@playwright/test';

/*
 * Login pacing. The backend enforces `throttle:5,1` on POST /auth/login
 * (5 logins per minute per client IP). All tests run from the same server,
 * so the counter is shared across the whole suite. We keep a safety
 * margin (3 logins per 70s window) and pace BEFORE the login request is
 * sent — that is the only place the counter can be honoured. `loginAs`
 * always calls `paceLogin`, so callers never need to remember it.
 */
const MAX_LOGINS_PER_WINDOW = 3;
const LOGIN_WINDOW_MS = 70_000;

let windowStart = 0;
let loginsInWindow = 0;

export async function paceLogin(page: Page): Promise<void> {
  const now = Date.now();
  if (loginsInWindow >= MAX_LOGINS_PER_WINDOW) {
    const waitMs = Math.max(0, LOGIN_WINDOW_MS - (now - windowStart));
    if (waitMs > 0) {
      console.log(`[paceLogin] sleeping ${Math.ceil(waitMs / 1000)}s before login (window full)`);
      await page.waitForTimeout(waitMs);
    }
    loginsInWindow = 0;
  }
  if (loginsInWindow === 0) windowStart = Date.now();
  loginsInWindow++;
  console.log(`[paceLogin] login #${loginsInWindow} in current window`);
}

/**
 * Shared UI helpers for the DairyPro test suite.
 *
 * loginAs: logs in and WAITS for the accessible-resources call to finish.
 *   Without this wait, navigating to a protected route immediately after
 *   login races with the async permission load and ProtectedRoute bounces
 *   the user to /dashboard (verified 2026-10-21).
 *
 * Also paces logins globally (see MAX_LOGINS_PER_WINDOW above) so the
 * whole suite stays under the backend's 5 logins/minute throttle.
 */
export async function loginAs(page: Page, phone: string, password: string = 'Password@123') {
  await paceLogin(page);
  await page.goto('/login');
  await page.getByRole('textbox', { name: /Enter your phone number/i }).fill(phone);
  await page.getByRole('textbox', { name: /Enter your password/i }).fill(password);

  // Register the response waiter BEFORE clicking Sign in so we cannot miss it.
  const permsLoaded = page
    .waitForResponse(
      (r) => r.url().includes('/users/accessible-resources') && r.status() === 200,
      { timeout: 15_000 }
    )
    .catch(() => undefined);

  await page.getByRole('button', { name: /Sign in/i }).click();
  await page.waitForURL(/.*dashboard/, { timeout: 30_000 });
  await permsLoaded;
}

/**
 * BusinessSwitcher / BranchSwitcher dropdown items are plain <button>
 * elements (NOT role="option"). These helpers click the trigger via its
 * title attribute and pick the option from the open dropdown container.
 */
export async function selectBusinessOption(page: Page, optionText: string) {
  const switcher = page.locator('div.relative', {
    has: page.locator('button[title^="Switch business"]'),
  });
  await switcher.locator('button[title^="Switch business"]').click();
  await switcher
    .locator('div.absolute')
    .getByRole('button', { name: new RegExp(optionText, 'i') })
    .click();
}

export async function selectBranchOption(page: Page, optionText: string | RegExp) {
  const switcher = page.locator('div.relative', {
    has: page.locator('button[title^="Switch branch"]'),
  });
  await switcher.locator('button[title^="Switch branch"]').click();
  await switcher
    .locator('div.absolute')
    .getByRole('button', { name: optionText })
    .click();
}

/**
 * Nav groups (Operations, Customer Management, ...) render as collapsible
 * <button> elements; their inner items are <Link> elements only visible
 * after the group is expanded.
 */
export async function expandNavGroup(page: Page, groupName: string) {
  await page.getByRole('button', { name: new RegExp(`^${groupName}$`, 'i') }).click();
}