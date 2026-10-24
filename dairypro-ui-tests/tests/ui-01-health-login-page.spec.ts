import { test, expect } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

test.describe('U01 — Health & Login Page', () => {
  test('frontend loads and login page works', async ({ page }) => {
    const monitor = attachMonitor(page);

    await page.goto('/login');
    await expect(page).toHaveURL(/.*login/);

    await expect(page.getByRole('textbox', { name: /Enter your phone number/i })).toBeVisible();
    await expect(page.getByRole('textbox', { name: /Enter your password/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Sign in/i })).toBeVisible();

    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('7507980750');
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('wrongpass123');
    await page.getByRole('button', { name: /Sign in/i }).click();
    await expect(page.getByText(/The provided credentials are incorrect/i)).toBeVisible({ timeout: 5000 });

    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('7507980750');
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('Avinash@1003');
    await page.getByRole('button', { name: /Sign in/i }).click();
    await page.waitForURL(/.*dashboard/, { timeout: 30_000 });

    await assertCleanMonitor(monitor, test.info());
  });
});