import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

/*
 * U07 — Branch 2 Creation for Both Businesses.
 *
 * Naming convention: branches are named "<Business Name> - <Region>".
 * The default (primary) branch created by PortalBusinessController uses
 * the label "Main Branch" (e.g. "Anand Dairy - Main Branch"); this spec
 * adds a second, region-appropriate branch with a descriptive name
 * (e.g. "Anand Dairy - Wagholi", "Gokul Dairy Farm - Hingane").
 *
 * Branch codes are intentionally left blank so the backend's
 * CodeGeneratorService generates them — this verifies the auto-generation
 * contract end-to-end.
 */
interface BranchSpec {
  businessName: string;
  branchName: string;
  address: string;
}

async function createBranch2(page: Page, phone: string, spec: BranchSpec) {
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
  await expect(page.getByText(`${spec.businessName} - Main Branch`)).toBeVisible({ timeout: 10_000 });

  // 3. Create New Branch
  await page.getByRole('button', { name: /Add Branch|Create Branch/i }).first().click();
  await page.waitForLoadState('networkidle');
  await expect(page.getByRole('heading', { name: /Create New Branch/i })).toBeVisible({ timeout: 10_000 });
  await page.waitForTimeout(500);

  // Fill branch form. Code is intentionally left blank so the backend
  // auto-generates it via CodeGeneratorService.
  await page.getByPlaceholder('Enter branch name').clear();
  await page.getByPlaceholder('Enter branch name').fill(spec.branchName);
  await page.getByPlaceholder('Enter branch address').clear();
  await page.getByPlaceholder('Enter branch address').fill(spec.address);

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
    // Verify the backend auto-generated a non-empty code.
    const generatedCode = body?.data?.code;
    if (!generatedCode || typeof generatedCode !== 'string' || generatedCode.length < 2) {
      throw new Error(`Branch code was not auto-generated: ${JSON.stringify(body)}`);
    }
    console.log(`Auto-generated branch code: ${generatedCode}`);
  }

  // Wait for modal to close
  const modalHeading = page.getByRole('heading', { name: /Create New Branch/i });
  try {
    await expect(modalHeading).toBeHidden({ timeout: 10_000 });
  } catch {
    await page.getByRole('button', { name: /Cancel/i }).click();
    await page.waitForTimeout(500);
  }

  // Check for error toast
  const errorToast = page.getByText(/error|failed|duplicate|already exists|unique|constraint/i);
  if (await errorToast.isVisible({ timeout: 2000 }).catch(() => false)) {
    const errorText = await errorToast.textContent();
    console.log('Branch creation error:', errorText);
    throw new Error('Branch creation failed: ' + errorText);
  }

  // Verify branch appears in the list
  await expect(page.locator('main').getByText(spec.branchName)).toBeVisible({ timeout: 15_000 });

  // 5. Switch to Branch Mode - select the newly created branch
  await page.getByRole('button', { name: /All Branches/ }).click();
  await page.locator('button').filter({ hasText: spec.branchName }).click();

  await expect(page.getByText('Branch Mode').first()).toBeVisible({ timeout: 5_000 });

  // 6. Switch back to Business Mode
  await page.getByRole('button', { name: new RegExp(spec.branchName) }).click();
  await page.locator('button')
    .filter({ hasText: 'All Branches' })
    .filter({ hasText: 'Business Mode' })
    .click();
  await expect(page.getByText('Business Mode').first()).toBeVisible({ timeout: 5_000 });
}

test.describe('U07 — Branch 2 Creation for Both Businesses', () => {

  test('owner 1 creates Anand Dairy - Wagholi and switches', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createBranch2(page, '9000000001', {
      businessName: 'Anand Dairy',
      branchName: 'Anand Dairy - Wagholi',
      address: 'Survey 25, Wagholi, Pune 412207',
    });
    await assertCleanMonitor(monitor, test.info());
  });

  test('owner 2 creates Gokul Dairy Farm - Hingane and switches', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createBranch2(page, '9000000002', {
      businessName: 'Gokul Dairy Farm',
      branchName: 'Gokul Dairy Farm - Hingane',
      address: 'Plot 42, Near Hanuman Mandir, Hingane, Pune 412106',
    });
    await assertCleanMonitor(monitor, test.info());
  });

});
