import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

async function createBranch2(page: Page, phone: string, branchCode: string) {
  // 1. Login
  await page.goto('/login');
  await page.getByRole('textbox', { name: /Enter your phone number/i }).fill(phone);
  await page.getByRole('textbox', { name: /Enter your password/i }).fill('Password@123');
  await page.getByRole('button', { name: /Sign in/i }).click();
  await page.waitForURL(/.*dashboard/, { timeout: 30_000 });

  // 2. Navigate to Branches page via Sidebar
  await page.getByRole('button', { name: /System Administration/i }).click();
  await page.getByRole('link', { name: /Branches/i }).click();
  await page.waitForLoadState('networkidle');

  // 2a. Assert Main Branch is present in list before creating Branch 2
  await expect(page.getByText('Main Branch')).toBeVisible({ timeout: 10_000 });

  // 3. Create New Branch
  await page.getByRole('button', { name: /Add Branch|Create Branch/i }).first().click();
  await page.waitForLoadState('networkidle');
  await expect(page.getByRole('heading', { name: /Create New Branch/i })).toBeVisible({ timeout: 10_000 });
  await page.waitForTimeout(500);

  // Clear and fill - use placeholder-based locators
  await page.getByPlaceholder('Enter branch name').clear();
  await page.getByPlaceholder('Enter branch name').fill('Branch 2');
  await page.getByPlaceholder('Enter branch code (auto-generates if left blank)').clear();
  await page.getByPlaceholder('Enter branch code (auto-generates if left blank)').fill(branchCode);
  await page.getByPlaceholder('Enter branch address').clear();
  await page.getByPlaceholder('Enter branch address').fill('Survey 25, Wagholi, Pune 412207');
  
  // Click and wait for API response
  const branchCreateResponse = page.waitForResponse(response => 
    response.url().includes('/api/v1/branches') && response.request().method() === 'POST',
    { timeout: 15_000 }
  ).catch(() => null);
  
  await page.getByRole('button', { name: /Create Branch/i }).click();
  await page.waitForLoadState('networkidle');
  
  // Check the API response
  const response = await branchCreateResponse;
  if (response) {
    const status = response.status();
    const body = await response.json().catch(() => ({}));
    console.log('Branch create API response:', status, body);
    if (status >= 400) {
      throw new Error(`Branch creation API failed: ${status} ${JSON.stringify(body)}`);
    }
  }
  
  // Wait for modal to close - if creation succeeds, modal closes and branch appears in list
  // If modal stays open, close it manually
  const modalHeading = page.getByRole('heading', { name: /Create New Branch/i });
  try {
    await expect(modalHeading).toBeHidden({ timeout: 10_000 });
  } catch {
    // Modal still open - close it using Cancel button or Escape
    await page.getByRole('button', { name: /Cancel/i }).click();
    await page.waitForTimeout(500);
  }
  
  // Check for error toast - try multiple selectors
  const errorToast = page.getByText(/error|failed|duplicate|already exists|unique|constraint/i);
  if (await errorToast.isVisible({ timeout: 2000 }).catch(() => false)) {
    const errorText = await errorToast.textContent();
    console.log('Branch creation error:', errorText);
    throw new Error('Branch creation failed: ' + errorText);
  }
  
  // Also check for any toast/message
  const anyToast = page.locator('[role="alert"], .toast, .alert, [class*="toast"]').first();
  if (await anyToast.isVisible({ timeout: 2000 }).catch(() => false)) {
    const toastText = await anyToast.textContent();
    console.log('Toast found:', toastText);
  }
  
  // Verify branch appears in the list
  await expect(page.locator('main').getByText('Branch 2')).toBeVisible({ timeout: 15_000 });

// 5. Switch to Branch Mode - select the newly created branch
  await page.getByRole('button', { name: /All Branches/ }).click();
  
  // Select the branch by name and code
  await page.locator('button')
    .filter({ hasText: 'Branch 2' })
    .filter({ hasText: branchCode })
    .click();
  
  // Strict Mode Violation avoidance - use .first()
  await expect(page.getByText('Branch Mode').first()).toBeVisible({ timeout: 5_000 });

  // 6. Switch back to Business Mode
  await page.getByRole('button', { name: /Branch 2/ }).click();
  
  // Select "All Branches" and "Business Mode" from dropdown
  await page.locator('button')
    .filter({ hasText: 'All Branches' })
    .filter({ hasText: 'Business Mode' })
    .click();
  
  await expect(page.getByText('Business Mode').first()).toBeVisible({ timeout: 5_000 });
}

test.describe('U07 — Branch 2 Creation for Both Businesses', () => {
  
  test('owner 1 creates Branch 2 and switches', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createBranch2(page, '9000000001', 'BR2');
    await assertCleanMonitor(monitor, test.info());
  });

  test('owner 2 creates Branch 2 and switches', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createBranch2(page, '9000000002', 'BR3');
    await assertCleanMonitor(monitor, test.info());
  });

});