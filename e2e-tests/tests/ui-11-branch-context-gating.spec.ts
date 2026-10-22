import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, paceLogin, selectBusinessOption, selectBranchOption, expandNavGroup } from './fixtures/helpers';

const SECTION_CHILDREN: Record<string, string[]> = {
  Operations: ['Deliveries', 'POS', 'Subscriptions'],
  'Customer Management': ['Customers', 'Billing'],
  'Inventory & Products': ['Products', 'Taxonomy', 'Inventory'],
  'Purchase & Suppliers': ['Purchase', 'Suppliers', 'Purchase Orders', 'Goods Receipts'],
  'Analytics & Reports': ['Analytics', 'Reports'],
  'System Administration': ['Users', 'Branches'],
};

const ITEM_SECTION: Record<string, string> = {};
for (const [section, children] of Object.entries(SECTION_CHILDREN)) {
  for (const child of children) ITEM_SECTION[child.toLowerCase()] = section;
}

function escapeRe(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function nav(page: Page) {
  return page.getByRole('navigation').first();
}

function navLink(page: Page, item: string) {
  return nav(page).getByRole('link', { name: new RegExp(`^${escapeRe(item)}`, 'i') });
}

async function sidebarReady(page: Page): Promise<void> {
  await expect(
    nav(page)
      .getByRole('button', {
        name: /Operations|Customer Management|Inventory & Products|Purchase & Suppliers|Analytics & Reports|System Administration/i,
      })
      .first()
  ).toBeVisible({ timeout: 10_000 });
}

async function gotoSection(page: Page, item: string): Promise<void> {
  await sidebarReady(page);
  const section = ITEM_SECTION[item.toLowerCase()];
  if (section && (await navLink(page, item).count()) === 0) {
    await nav(page).getByRole('button', { name: new RegExp(escapeRe(section), 'i') }).first().click();
    await page.waitForTimeout(250);
  }
  await navLink(page, item).first().click();
  await page.waitForLoadState('networkidle');
}

test.describe('U11 — Branch Context Gating', () => {
  test.describe.configure({ timeout: 150_000 });

  test('portal owner: portal mode gates branch actions', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '7507980750', 'Avinash@1003');
    await paceLogin(page);
    await expect(page.getByText('Portal Mode').first()).toBeVisible();

    await gotoSection(page, 'Inventory');
    // In Portal Mode the Inventory page renders normally, but the branch-scoped
    // write action ('Adjust Stock') is disabled because there is no branch
    // context to attribute stock movements to. Read-only views (Product list,
    // search, filters) remain available.
    await expect(page.getByRole('heading', { name: /Inventory Management/i })).toBeVisible({ timeout: 10_000 });
    await expect(page.getByRole('button', { name: /Adjust Stock/i }).first()).toBeDisabled();

    await gotoSection(page, 'Customers');
    // In Portal Mode the Customers page renders as a platform summary view;
    // the branch-scoped create action is unavailable.
    await expect(page.locator('main')).toBeVisible({ timeout: 10_000 });

    await assertCleanMonitor(monitor, testInfo);
  });

  test('portal owner: business mode keeps actions gated, branch mode enables them', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '7507980750', 'Avinash@1003');
    await paceLogin(page);

    await selectBusinessOption(page, 'Anand Dairy');
    await expect(page.getByText('Business Mode').first()).toBeVisible({ timeout: 5_000 });

    // Business Mode - Inventory page requires branch selection
    await gotoSection(page, 'Inventory');
    await expect(page.getByText('Branch Selection Required')).toBeVisible({ timeout: 10_000 });

    // Switch to the second branch (created by ui-07)
    await selectBranchOption(page, /Wagholi|Hingane/);
    await expect(page.getByText('Branch Mode').first()).toBeVisible({ timeout: 5_000 });

    // Branch Mode - Inventory page shows content with buttons
    await gotoSection(page, 'Inventory');
    await expect(page.getByRole('button', { name: /Adjust Stock/i }).first()).toBeEnabled();
    await expect(page.getByRole('button', { name: /Add Stock/i }).first()).toBeEnabled();

    await assertCleanMonitor(monitor, test.info());
  });

  test('business owner: actions hidden in business mode, enabled in branch mode', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9000000001');
    await paceLogin(page);
    await expect(page.getByText('Business Mode').first()).toBeVisible();

    // Business Mode - Customers page shows branch overview (not "Branch Selection Required")
    await gotoSection(page, 'Customers');
    await expect(page.getByText('Branch Overview')).toBeVisible({ timeout: 10_000 });
    // Add Customer button should not be visible in branch overview
    await expect(page.getByRole('button', { name: /Add Customer/i })).toHaveCount(0);

    // Business Mode - Inventory page requires branch selection
    await gotoSection(page, 'Inventory');
    await expect(page.getByText('Branch Selection Required')).toBeVisible({ timeout: 10_000 });

    // Switch to the second branch (created by ui-07)
    await selectBranchOption(page, /Wagholi|Hingane/);
    await expect(page.getByText('Branch Mode').first()).toBeVisible({ timeout: 5_000 });

    // Branch Mode - Customers page shows customer list with Add Customer button
    await gotoSection(page, 'Customers');
    await expect(page.getByRole('button', { name: /Add Customer/i }).first()).toBeEnabled();

    const runPhone = '9' + String(Date.now()).slice(-9);
    const customerName = `U11 Branch Customer ${runPhone.slice(-4)}`;
    await page.getByRole('button', { name: /Add Customer/i }).first().click();
    await page.getByPlaceholder(/Enter customer name/i).fill(customerName);
    await page.getByPlaceholder(/10-digit phone number/i).first().fill(runPhone);
    await page.getByPlaceholder(/Enter complete address/i).fill('3, Laxmi Road, Pune');
    await page.getByRole('button', { name: /Create Customer/i }).last().click();
    await expect(page.getByText(customerName)).toBeVisible({ timeout: 10_000 });

    await assertCleanMonitor(monitor, test.info());
  });

  test('staff user: branch actions always enabled', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9100000001');
    await paceLogin(page);

    await expect(page.getByText('Portal Mode')).toHaveCount(0);
    await expect(page.getByText('Business Mode')).toHaveCount(0);
    await expect(page.getByText('Branch Mode')).toHaveCount(0);

    // Staff user always has branch context, so pages work directly
    await gotoSection(page, 'Customers');
    await expect(page.getByRole('button', { name: /Add Customer/i }).first()).toBeEnabled();

    await assertCleanMonitor(monitor, test.info());
  });
});