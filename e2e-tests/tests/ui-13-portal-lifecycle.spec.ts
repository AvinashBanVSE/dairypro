import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, paceLogin, selectBusinessOption } from './fixtures/helpers';

test.describe('U13 — Portal Lifecycle', () => {
  test.describe.configure({ timeout: 120_000 });
  test('portal owner manages businesses, settings, profile', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '7507980750', 'Avinash@1003');
    await paceLogin(page);
    await expect(page.getByText('Portal Mode').first()).toBeVisible();

    await page.goto('/portal');
    await page.waitForLoadState('networkidle');
    await expect(page.getByText('Anand Dairy').first()).toBeVisible();
    await expect(page.getByText('Gokul Dairy Farm').first()).toBeVisible();

    // Platform statistics are rendered on the portal page itself.
    await expect(page.getByText(/Total Businesses/i).first()).toBeVisible();
    await expect(page.getByText(/Total Users/i).first()).toBeVisible();
    await expect(page.getByText(/Branches:/i).first()).toBeVisible();

    // Provisioning entry points exist for each business.
    await expect(page.getByRole('link', { name: /View Details/i }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: /Add Owner/i }).first()).toBeVisible();

    // Business profile (edit contact phone for the selected business).
    await selectBusinessOption(page, 'Anand Dairy');
    await expect(page.getByText('Business Mode').first()).toBeVisible({ timeout: 5_000 });

    await page.goto('/business-profile');
    await page.waitForLoadState('networkidle');
    await expect(page.getByRole('main').getByRole('heading', { name: /Business Profile/i })).toBeVisible();
    await expect(page.getByText('Basic Information').first()).toBeVisible();

    const phoneField = page
      .getByRole('main')
      .getByText('Phone', { exact: true })
      .first()
      .locator('xpath=following::input[1]');
    await expect(phoneField).toBeVisible();
    await phoneField.fill('9000000009');
    await page.getByRole('button', { name: /Save Changes/i }).last().click();
    await expect(page.getByText(/updated|saved|success/i).first()).toBeVisible({ timeout: 10_000 });

    // System settings / integration config renders with safe defaults.
    await page.goto('/portal/integrations/ola-maps');
    await page.waitForLoadState('networkidle');
    await expect(page.getByPlaceholder(/Enter your Ola Maps Client ID/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /Save Changes/i }).first()).toBeVisible();

    await assertCleanMonitor(monitor, test.info());
  });
});