import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, paceLogin } from './fixtures/helpers';

test.describe('U04 — Create Business 2 (Gokul Dairy Farm)', () => {
  test.describe.configure({ timeout: 180_000 });
  test('portal owner creates Gokul Dairy Farm and owner', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '7507980750', 'Avinash@1003');
    await paceLogin(page);

    // Step 2: Navigate /portal - business list renders
    await page.goto('/portal');
    await page.waitForLoadState('networkidle');
    await expect(page.getByRole('heading', { name: /Portal Dashboard/i })).toBeVisible();

    // Check if Gokul Dairy Farm already exists (from previous run)
    const gokulExists = (await page.getByText('Gokul Dairy Farm', { exact: true }).count()) > 0;
    if (!gokulExists) {
      // Step 3: Click "Create Business" - form opens
      await page.getByRole('button', { name: /Create Business/i }).first().click();
      await page.waitForLoadState('networkidle');
      await expect(page.getByRole('heading', { name: /Create New Business/i })).toBeVisible();

      // Step 4: Fill business form
      await page.locator('#business_name').fill('Gokul Dairy Farm');
      await page.locator('#business_code').fill('GOK');
      await page.locator('#contact_person').fill('Suresh Deshmukh');
      await page.locator('#email').fill('suresh.deshmukh@gokuldairy.in');
      await page.locator('#phone').fill('9000000002');

      const selects = page.locator('main select');
      await selects.nth(0).selectOption({ label: 'Dairy' });
      await selects.nth(1).selectOption({ label: 'Standard' });

      await page.locator('#address').fill('45, Station Road, Nashik, Maharashtra 422001');
      await page.getByRole('button', { name: 'Create Business' }).click();

      // Step 5: Success - toast + business row appears
      await page.waitForURL(/\/portal$/, { timeout: 30_000 });
      await page.waitForLoadState('networkidle');
      await expect(page.getByText('Gokul Dairy Farm').first()).toBeVisible({ timeout: 15_000 });
    } else {
      // Business exists, verify it's visible
      await expect(page.getByText('Gokul Dairy Farm').first()).toBeVisible({ timeout: 15_000 });
    }

    // Step 6: Click the business → "Create Owner"
    const card = page
      .getByText('Gokul Dairy Farm', { exact: true })
      .first()
      .locator('xpath=ancestor::div[.//a[contains(., "Add Owner")]][1]');
    await card.getByRole('link', { name: /Add Owner/i }).click();
    await page.waitForLoadState('networkidle');
    await expect(page.getByRole('heading', { name: /Create Business Owner/i })).toBeVisible();

    // Step 7: Fill owner form
    await page.locator('#name').fill('Suresh Deshmukh');
    await page.locator('#phone').fill('9000000002');
    await page.locator('#email').fill('suresh.deshmukh@gokuldairy.in');
    await page.locator('#password').fill('Password@123');

    // Primary Branch - it's a combobox (shadcn select), click and select "Main Branch"
    const branchCombobox = page.getByRole('combobox', { name: /Primary Branch/i });
    if (await branchCombobox.isVisible({ timeout: 2000 }).catch(() => false)) {
      await branchCombobox.click();
      await page.getByRole('option', { name: /Main Branch/i }).click();
    }

    // Step 8: Success toast + owner listed on business detail page
    await page.getByRole('button', { name: /Create Business Owner/i }).click();
    await expect(page.getByText(/created successfully/i)).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText('Suresh Deshmukh').first()).toBeVisible({ timeout: 10_000 });

    // Step 9: Logout
    await page.getByRole('button', { name: /Logout|Sign out/i }).first().click();
    await page.waitForURL(/.*login/, { timeout: 10_000 });

    await assertCleanMonitor(monitor, test.info());
  });
});