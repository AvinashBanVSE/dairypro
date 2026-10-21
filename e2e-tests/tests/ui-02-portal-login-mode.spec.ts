import { test, expect } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

test.describe('U02 — Portal Owner Login & Mode', () => {
  test('portal owner sees Portal Mode, BusinessSwitcher, no BranchSwitcher', async ({ page }) => {
    const monitor = attachMonitor(page);

    await page.goto('/login');
    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('7507980750');
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('Avinash@1003');
    await page.getByRole('button', { name: /Sign in/i }).click();
    await page.waitForURL(/.*dashboard/, { timeout: 30_000 });

    await expect(page.getByText('Portal Mode').first()).toBeVisible();
    await expect(page.getByRole('button', { name: /All Businesses/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /All Branches/ })).toHaveCount(0);

    await expect(page.getByRole('link', { name: 'Dashboard', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Portal', exact: true }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: 'Manage Users' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Manage Branches' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Portal Dashboard' })).toBeVisible();

    await assertCleanMonitor(monitor, test.info());
  });
});