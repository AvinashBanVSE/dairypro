import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, selectBranchOption } from './fixtures/helpers';

/**
 * Test that Purchase Order form dropdowns respect branch scope after the
 * cross-branch data leak fix (2026-10-26).
 *
 * This test verifies:
 * 1. Wagholi branch PO form shows ONLY Wagholi products/suppliers
 * 2. Main branch PO form shows ONLY Main products/suppliers
 * 3. Branch switch updates dropdown options live (no stale cache)
 *
 * Test data:
 * - LEAKTEST-WAGHOLI-PRODUCT / LEAKTEST-WAGHOLI-SUPPLIER (Wagholi branch)
 * - U12 Test Supplier (created in ui-12, shared across branches)
 * - Full Cream Milk 1L, Toned Milk 500ml, Greek Yogurt 150g (Main branch)
 *
 * Key IDs:
 * - Anand business: dec40cde-5bee-469c-bd4e-340ebb01fef5
 * - Main branch: 01a17123-c2be-73ae-bbeb-7b22fa889c3c
 * - Wagholi branch: 01a17123-eb92-7037-b178-0315cac3b2de
 */

const BO = '9000000001';

test.describe('U15 — Branch-scoped Purchase Orders', () => {
  test.describe.configure({ timeout: 120_000, mode: 'serial' });

  test('Wagholi branch: PO form shows only Wagholi products/suppliers', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, BO);

    // Switch to Wagholi branch
    await selectBranchOption(page, /Wagholi/);

    // Navigate to new PO form
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(500);

    // Verify supplier dropdown contains ONLY Wagholi supplier
    const supplierSelect = page.locator('main select').nth(0);
    await expect(supplierSelect).toBeVisible();

    const supplierOptions = await supplierSelect.locator('option').allTextContents();
    const hasWagholiSupplier = supplierOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-SUPPLIER'));
    const hasMainSupplier = supplierOptions.some(opt => opt.includes('U12 Test Supplier'));

    expect(hasWagholiSupplier).toBe(true, 'Wagholi supplier should be in dropdown');
    expect(hasMainSupplier).toBe(false, 'Main supplier should NOT be in Wagholi dropdown (leak fix)');

    // Verify product dropdown contains ONLY Wagholi products
    const productSelect = page.locator('main select').nth(1);
    await expect(productSelect).toBeVisible();

    const productOptions = await productSelect.locator('option').allTextContents();
    const hasWagholiProduct = productOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    const hasMainProduct = productOptions.some(opt => opt.includes('Full Cream Milk 1L'));

    expect(hasWagholiProduct).toBe(true, 'Wagholi product should be in dropdown');
    expect(hasMainProduct).toBe(false, 'Main product should NOT be in Wagholi dropdown (leak fix)');

    await assertCleanMonitor(monitor, testInfo);
  });

  test('Main branch → Wagholi: dropdown updates live after branch switch', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, BO);

    // Start on Main branch
    await selectBranchOption(page, /Main Branch/);
    await page.waitForTimeout(500);

    // Create PO on Main branch
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(500);

    // Verify Main branch products/suppliers are present
    const productSelect = page.locator('main select').nth(1);
    const productOptions = await productSelect.locator('option').allTextContents();
    const hasMainProduct = productOptions.some(opt => opt.includes('Full Cream Milk 1L'));
    expect(hasMainProduct).toBe(true, 'Main product should be in Main branch dropdown');

    // Switch to Wagholi branch
    await selectBranchOption(page, /Wagholi/);
    await page.waitForTimeout(800); // Wait for cache invalidation

    // Verify dropdown NOW shows Wagholi products (not stale Main cache)
    const wagholiOptions = await page.locator('main select').nth(1).locator('option').allTextContents();
    const hasWagholiProduct = wagholiOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(hasWagholiProduct).toBe(true, 'Wagholi product should appear after branch switch');

    // Verify Main product is gone (no leak)
    const hasMainProductAfterSwitch = wagholiOptions.some(opt => opt.includes('Full Cream Milk 1L'));
    expect(hasMainProductAfterSwitch).toBe(false, 'Main product should NOT appear in Wagholi dropdown (no leak)');

    await assertCleanMonitor(monitor, testInfo);
  });

  test('Wagholi branch → Main branch: dropdown updates live after branch switch', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, BO);

    // Start on Wagholi branch
    await selectBranchOption(page, /Wagholi/);
    await page.waitForTimeout(500);

    // Verify Wagholi products are present
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(500);

    const productSelect = page.locator('main select').nth(1);
    const wagholiOptions = await productSelect.locator('option').allTextContents();
    const hasWagholiProduct = wagholiOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(hasWagholiProduct).toBe(true, 'Wagholi product should be in Wagholi dropdown');

    // Switch to Main branch
    await selectBranchOption(page, /Main Branch/);
    await page.waitForTimeout(800); // Wait for cache invalidation

    // Verify dropdown NOW shows Main products (not stale Wagholi cache)
    const mainOptions = await page.locator('main select').nth(1).locator('option').allTextContents();
    const hasMainProduct = mainOptions.some(opt => opt.includes('Full Cream Milk 1L'));
    expect(hasMainProduct).toBe(true, 'Main product should appear after branch switch');

    // Verify Wagholi product is gone (no leak)
    const hasWagholiProductAfterSwitch = mainOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(hasWagholiProductAfterSwitch).toBe(false, 'Wagholi product should NOT appear in Main branch dropdown (no leak)');

    await assertCleanMonitor(monitor, testInfo);
  });
});
