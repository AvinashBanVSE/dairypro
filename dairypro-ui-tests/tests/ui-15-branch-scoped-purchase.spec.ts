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
 * 4. A purchase order is actually CREATED on the Wagholi branch (full form
 *    submit) — regression test for the global order_number unique constraint
 *    that made the first PO in a second branch fail with HTTP 400.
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

  /**
   * Read the option texts of a <select> once it contains a substring, polling
   * instead of sleeping a fixed amount. The PO form's product/supplier options
   * load asynchronously after a branch switch (cache invalidation + re-fetch),
   * so we wait for the expected content deterministically rather than pausing
   * an arbitrary 500/800ms. Returns the resolved option texts.
   */
  async function pollSelectOptions(page: Page, selectIndex: number, contains: string): Promise<string[]> {
    await expect
      .poll(
        async () => {
          const opts = await page.locator('main select').nth(selectIndex).locator('option').allTextContents();
          return opts.some((o) => o.includes(contains));
        },
        { timeout: 10_000, message: `select #${selectIndex} should contain "${contains}"` }
      )
      .toBe(true);
    return page.locator('main select').nth(selectIndex).locator('option').allTextContents();
  }

  test('Wagholi branch: PO form shows only Wagholi products/suppliers', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, BO);

    // Switch to Wagholi branch
    await selectBranchOption(page, /Wagholi/);

    // Navigate to new PO form
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');

    // Verify supplier dropdown contains ONLY Wagholi supplier (poll until loaded)
    const supplierOptions = await pollSelectOptions(page, 0, 'LEAKTEST-WAGHOLI-SUPPLIER');
    const hasWagholiSupplier = supplierOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-SUPPLIER'));
    const hasMainSupplier = supplierOptions.some(opt => opt.includes('U12 Test Supplier'));

    expect(hasWagholiSupplier).toBe(true, 'Wagholi supplier should be in dropdown');
    expect(hasMainSupplier).toBe(false, 'Main supplier should NOT be in Wagholi dropdown (leak fix)');

    // Verify product dropdown contains ONLY Wagholi products (poll until loaded)
    const productOptions = await pollSelectOptions(page, 1, 'LEAKTEST-WAGHOLI-PRODUCT');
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

    // Create PO on Main branch
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');

    // Verify Main branch products/suppliers are present (poll until loaded)
    const productOptions = await pollSelectOptions(page, 1, 'Full Cream Milk 1L');
    const hasMainProduct = productOptions.some(opt => opt.includes('Full Cream Milk 1L'));
    expect(hasMainProduct).toBe(true, 'Main product should be in Main branch dropdown');

    // Switch to Wagholi branch
    await selectBranchOption(page, /Wagholi/);

    // Verify dropdown NOW shows Wagholi products (not stale Main cache); poll until cache invalidated
    const wagholiOptions = await pollSelectOptions(page, 1, 'LEAKTEST-WAGHOLI-PRODUCT');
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

    // Verify Wagholi products are present (poll until loaded)
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');

    const wagholiOptions = await pollSelectOptions(page, 1, 'LEAKTEST-WAGHOLI-PRODUCT');
    const hasWagholiProduct = wagholiOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(hasWagholiProduct).toBe(true, 'Wagholi product should be in Wagholi dropdown');

    // Switch to Main branch
    await selectBranchOption(page, /Main Branch/);

    // Verify dropdown NOW shows Main products (not stale Wagholi cache); poll until cache invalidated
    const mainOptions = await pollSelectOptions(page, 1, 'Full Cream Milk 1L');
    const hasMainProduct = mainOptions.some(opt => opt.includes('Full Cream Milk 1L'));
    expect(hasMainProduct).toBe(true, 'Main product should appear after branch switch');

    // Verify Wagholi product is gone (no leak)
    const hasWagholiProductAfterSwitch = mainOptions.some(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(hasWagholiProductAfterSwitch).toBe(false, 'Wagholi product should NOT appear in Main branch dropdown (no leak)');

    await assertCleanMonitor(monitor, testInfo);
  });

  test('Wagholi branch: create a purchase order (full form submit)', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, BO);

    // Switch to Wagholi branch
    await selectBranchOption(page, /Wagholi/);

    // Navigate to new PO form
    await page.goto('/purchase/orders/new');
    await page.waitForLoadState('networkidle');

    // Fill the form: select Wagholi supplier + product (poll until loaded)
    const selects = page.locator('main select');

    // Select LEAKTEST-WAGHOLI-SUPPLIER explicitly (not index — safer)
    const supplierOptions = await pollSelectOptions(page, 0, 'LEAKTEST-WAGHOLI-SUPPLIER');
    const supplierIdx = supplierOptions.findIndex(opt => opt.includes('LEAKTEST-WAGHOLI-SUPPLIER'));
    expect(supplierIdx).toBeGreaterThan(0, 'Wagholi supplier option should exist');
    await selects.nth(0).selectOption({ index: supplierIdx });

    const productOptions = await pollSelectOptions(page, 1, 'LEAKTEST-WAGHOLI-PRODUCT');
    const productIdx = productOptions.findIndex(opt => opt.includes('LEAKTEST-WAGHOLI-PRODUCT'));
    expect(productIdx).toBeGreaterThan(0, 'Wagholi product option should exist');
    await selects.nth(1).selectOption({ index: productIdx });

    // The product select's value must actually be stored in the form state
    // (regression: handleItemChange previously dropped product_variant_id when
    // the second queued update rebuilt formData from a stale snapshot).
    const selectedProductId = await selects.nth(1).inputValue();
    expect(selectedProductId, 'product_variant_id should be selected').not.toBe('');

    // Fill quantity and unit cost
    const numberInputs = page.locator('main input[type="number"]');
    await numberInputs.nth(0).fill('100');
    await numberInputs.nth(1).fill('50');

    // Submit the form
    await page.getByRole('button', { name: /Create Order/i }).click();

    // Wait for success — either a redirect, success toast, or the PO row appears
    await expect
      .poll(async () => {
        const url = page.url();
        const toast = await page.getByText(/created|success/i).first().count().catch(() => 0);
        return (url.includes('/purchase/orders') && !url.endsWith('/new')) || toast > 0;
      }, { timeout: 20_000, message: 'PO creation should succeed (redirect or success toast)' })
      .toBe(true);

    await assertCleanMonitor(monitor, testInfo);
  });
});
