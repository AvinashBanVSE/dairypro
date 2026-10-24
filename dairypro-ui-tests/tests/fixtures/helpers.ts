import { Page } from '@playwright/test';

/*
 * Login pacing, per (phone) account.
 *
 * Backend evidence (api-backend, read-only 2026-10-23):
 *   app/Providers/AppServiceProvider.php:81-84
 *     // Login: 5 attempts per minute per (phone, IP) pair. Different accounts
 *     // get independent buckets...
 *     RateLimiter::for('login', fn ($r) => Limit::perMinute(5)->by($r->input('phone').'|'.$r->ip()));
 *
 * The throttle is keyed by (phone, IP), so DIFFERENT accounts never share a
 * bucket. The old suite-wide global counter (3 logins / 70s for ALL accounts)
 * made unrelated accounts wait for each other, adding ~20 minutes of dead time
 * to the full run. Verified by the temporary rate-limit probe (2026-10-23):
 * account A → 200×5 then 429; account B logs straight in (200) while A is
 * throttled; the bucket resets after the 60s window.
 *
 * We pace per PHONE with a safety margin (4 per 60s, under the backend's 5/min)
 * and only BEFORE the login request is sent. `loginAs` always calls
 * `paceLogin`, so specs must NOT call `paceLogin` again after `loginAs` —
 * a second call would consume an extra slot without sending a login.
 */
const MAX_LOGINS_PER_WINDOW = 4;
const LOGIN_WINDOW_MS = 60_000;

const windowByPhone = new Map<string, { start: number; count: number }>();

export async function paceLogin(page: Page, phone: string): Promise<void> {
  const now = Date.now();
  const win = windowByPhone.get(phone);
  if (!win || now - win.start >= LOGIN_WINDOW_MS) {
    windowByPhone.set(phone, { start: now, count: 1 });
    console.log(`[paceLogin] ${phone} login #1 in current window`);
    return;
  }
  if (win.count >= MAX_LOGINS_PER_WINDOW) {
    const waitMs = Math.max(0, LOGIN_WINDOW_MS - (now - win.start));
    if (waitMs > 0) {
      console.log(`[paceLogin] ${phone} sleeping ${Math.ceil(waitMs / 1000)}s before login (window full)`);
      await page.waitForTimeout(waitMs);
    }
    windowByPhone.set(phone, { start: Date.now(), count: 1 });
    console.log(`[paceLogin] ${phone} login #1 in a fresh window`);
    return;
  }
  win.count++;
  console.log(`[paceLogin] ${phone} login #${win.count} in current window`);
}

/**
 * Shared UI helpers for the DairyPro test suite.
 *
 * loginAs: logs in and WAITS for the accessible-resources call to finish.
 *   Without this wait, navigating to a protected route immediately after
 *   login races with the async permission load and ProtectedRoute bounces
 *   the user to /dashboard (verified 2026-10-21).
 *
 * Also paces logins per phone (see MAX_LOGINS_PER_WINDOW above) so the
 * backend's 5 logins/minute per (phone, IP) throttle is never exceeded.
 */
export async function loginAs(page: Page, phone: string, password: string = 'Password@123') {
  await paceLogin(page, phone);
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