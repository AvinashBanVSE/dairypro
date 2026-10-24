import { test, expect } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

test.describe('U05 — Business Owner 1 Branch Mode', () => {
  test('owner 1 sees Business Mode, no BusinessSwitcher, BranchSwitcher visible', async ({ page }) => {
    const monitor = attachMonitor(page);

    await page.goto('/login');
    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('9000000001');
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('Password@123');
    await page.getByRole('button', { name: /Sign in/i }).click();
    await page.waitForURL(/.*dashboard/, { timeout: 30_000 });

    await expect(page.getByText('Business Mode')).toBeVisible();
    await expect(page.getByRole('button', { name: /All Businesses/ })).toHaveCount(0);
    await expect(page.getByRole('button', { name: /All Branches/ })).toBeVisible();

    // Sidebar top-level sections are expandable <button>s, not links
    await expect(page.getByRole('button', { name: /Operations/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Customer Management/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Inventory & Products/i })).toBeVisible();

    // Users/Branches live under the collapsed System Administration section
    await page.getByRole('button', { name: /System Administration/i }).click();
    await expect(page.getByRole('link', { name: /Users/i })).toBeVisible();
    await expect(page.getByRole('link', { name: /Branches/i })).toBeVisible();

    await expect(page.getByRole('link', { name: /Portal/i })).toHaveCount(0);

    await assertCleanMonitor(monitor, test.info());
  });
});